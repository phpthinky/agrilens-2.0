<?php

namespace App\Http\Controllers;

use App\Models\Barangay;
use App\Models\Farm;
use App\Models\Farmer;
use App\Services\FarmBoundary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FarmController extends Controller
{
    public function __construct(private readonly FarmBoundary $boundary)
    {
    }

    private function rules(?Farm $farm = null): array
    {
        return [
            'farmer_id' => 'required|exists:farmers,id',
            'location_barangay_id' => 'required|exists:barangays,id',
            'farm_name' => ['required', 'string', 'max:255', function ($attribute, $value, $fail) use ($farm) {
                if ($same = Farm::withSameName($value, $farm?->id)) {
                    $owner = $same->farmer?->full_name ? " (farmer: {$same->farmer->full_name})" : '';
                    $fail("A farm named \"{$same->farm_name}\" already exists{$owner}. Give each farm its own letter or number, e.g. \"" . Farm::suggestName($value, $farm?->id) . '".');
                }
            }],
            'farm_address' => 'nullable|string',
            'area_hectares' => 'nullable|numeric|min:0.0001',
            'farm_type' => 'required|string|in:Riceland,Cornland,Vegetable Farm,Fruit Orchard,Coconut Farm,Mixed Crops,Pasture Land,Fish Pond,Other',
            'polygon_coordinates' => 'nullable',
            'location_source' => 'nullable|in:live,manual,corrected',
            'display_latitude' => 'nullable|numeric|between:-90,90',
            'display_longitude' => 'nullable|numeric|between:-180,180',
            'description' => 'nullable|string',
            'land_tenure' => 'nullable|string|in:Owned,Rented,Shared/Partnership,Caretaker,Government Land,Other',
            'irrigation_type' => 'nullable|string|in:Irrigated,Rainfed,Partially Irrigated,Not Applicable',
            'slope_category' => 'nullable|string|in:Flat (0-3%),Gently Rolling (3-8%),Rolling (8-15%),Moderately Steep (15-25%),Steep (25-35%),Very Steep (>35%)',
            'elevation_meters' => 'nullable|numeric|min:0|max:5000',
            'current_crops' => 'nullable|string',
            'established_year' => 'nullable|integer|min:1900|max:' . date('Y'),
            'notes' => 'nullable|string',
        ];
    }

    public function index(Request $request)
    {
        $query = Auth::user()->getAccessibleFarms()->with(['farmer', 'locationBarangay']);

        if ($request->filled('search')) {
            $query->search($request->search);
        }
        if ($request->filled('farmer')) {
            $query->byFarmer($request->farmer);
        }
        if ($request->filled('location_barangay')) {
            $query->byLocationBarangay($request->location_barangay);
        }
        if ($request->filled('farm_type')) {
            $query->where('farm_type', $request->farm_type);
        }
        if ($request->filled('status')) {
            $request->status === 'active' ? $query->active() : $query->where('is_active', false);
        }

        $sortBy = $request->get('sort', 'farm_name');
        $sortOrder = $request->get('order', 'asc');
        $query->orderBy($sortBy, $sortOrder);

        $farms = $query->paginate(20)->withQueryString();
        $farmers = Farmer::active()->orderBy('last_name')->get();
        $barangays = Barangay::active()->orderBy('name')->get();

        return view('farms.index', compact('farms', 'farmers', 'barangays'));
    }

    public function create(Request $request)
    {
        $farmers = Farmer::active()->with('barangay')->orderBy('last_name')->get();
        $barangays = Barangay::active()->orderBy('name')->get();
        $selectedFarmer = $request->get('farmer_id') ? Farmer::find($request->get('farmer_id')) : null;

        $takenNames = Farm::pluck('farm_name');

        return view('farms.create', compact('farmers', 'barangays', 'selectedFarmer', 'takenNames'));
    }

    public function store(Request $request)
    {
        $request->merge(['farm_name' => Farm::cleanName($request->input('farm_name'))]);
        $validated = $request->validate($this->rules());
        $validated['is_active'] = $request->boolean('is_active', true);

        $validated['polygon_coordinates'] = $this->boundary->normalize($request->input('polygon_coordinates'));

        if (!empty($validated['polygon_coordinates']) && count($validated['polygon_coordinates']) >= 3) {
            if ($overlap = $this->boundary->findOverlappingFarm($validated['polygon_coordinates'])) {
                return back()->withErrors([
                    'polygon_coordinates' => "The farm boundary overlaps with existing farm '{$overlap->farm_name}'. Please adjust coordinates.",
                ])->withInput();
            }

            $center = (new Farm(['polygon_coordinates' => $validated['polygon_coordinates']]))->calculateCenterPoint();
            $validated['display_latitude'] ??= $center['lat'] ?? null;
            $validated['display_longitude'] ??= $center['lng'] ?? null;
            $validated['location_source'] = $validated['location_source'] ?? 'live';
        } elseif (!empty($validated['display_latitude']) && !empty($validated['display_longitude'])) {
            $validated['location_source'] = 'manual';
        }


        $farm = Farm::create($validated);

        return redirect()->route('farms.show', $farm)
            ->with('success', "Farm '{$farm->farm_name}' created successfully.");
    }

    public function show(Farm $farm)
    {
        $this->authorise($farm);
        $farm->load(['farmer.barangay', 'locationBarangay', 'soilSamples' => fn ($q) => $q->latest('sample_date')]);
        return view('farms.show', compact('farm'));
    }

    public function edit(Farm $farm)
    {
        $this->authorise($farm);
        $farmers = Farmer::active()->with('barangay')->orderBy('last_name')->get();
        $barangays = Barangay::active()->orderBy('name')->get();

        $takenNames = Farm::whereKeyNot($farm->id)->pluck('farm_name');

        return view('farms.edit', compact('farm', 'farmers', 'barangays', 'takenNames'));
    }

    public function update(Request $request, Farm $farm)
    {
        $this->authorise($farm);
        $request->merge(['farm_name' => Farm::cleanName($request->input('farm_name'))]);
        $validated = $request->validate($this->rules($farm));
        $validated['is_active'] = $request->boolean('is_active', true);

        $validated['polygon_coordinates'] = $this->boundary->normalize($request->input('polygon_coordinates'));

        if (!empty($validated['polygon_coordinates']) && count($validated['polygon_coordinates']) >= 3) {
            if ($overlap = $this->boundary->findOverlappingFarm($validated['polygon_coordinates'], excludeFarmId: $farm->id)) {
                return back()->withErrors([
                    'polygon_coordinates' => "The farm boundary overlaps with existing farm '{$overlap->farm_name}'. Please adjust coordinates.",
                ])->withInput();
            }

            $center = (new Farm(['polygon_coordinates' => $validated['polygon_coordinates']]))->calculateCenterPoint();
            $validated['display_latitude'] = $center['lat'] ?? $validated['display_latitude'];
            $validated['display_longitude'] = $center['lng'] ?? $validated['display_longitude'];
            $validated['location_source'] = $validated['location_source'] ?? 'live';
        }


        $farm->update($validated);

        return redirect()->route('farms.show', $farm)
            ->with('success', 'Farm updated successfully.');
    }

    public function destroy(Farm $farm)
    {
        $this->authorise($farm);
        $farmName = $farm->farm_name;
        $farmerName = $farm->farmer->full_name;

        $farm->delete();

        return redirect()->route('farms.index')
            ->with('success', "Farm '{$farmName}' owned by {$farmerName} has been deleted successfully.");
    }

    private function authorise(Farm $farm): void
    {
        if (!Auth::user()->getAccessibleFarms()->whereKey($farm->id)->exists()) {
            abort(403);
        }
    }

    // ── AJAX / API endpoints for the map ────────────────────────────

    public function getFarmersByBarangay(Request $request)
    {
        $barangayId = $request->get('barangay_id');
        if (!$barangayId) {
            return response()->json([]);
        }

        $farmers = Farmer::active()
            ->where('barangay_id', $barangayId)
            ->orderBy('last_name')->orderBy('first_name')
            ->get()
            ->map(fn ($f) => [
                'id' => $f->id,
                'name' => $f->full_name,
                'barangay' => $f->barangay->name,
                'farmer_type' => $f->farmer_type,
            ]);

        return response()->json($farmers);
    }

    public function getFarmsForMap(Request $request)
    {
        $query = Farm::with(['farmer', 'locationBarangay'])->active()->whereNotNull('display_latitude');

        if ($request->filled('barangay_id')) {
            $query->where('location_barangay_id', $request->barangay_id);
        }
        if ($request->filled('farm_type')) {
            $query->where('farm_type', $request->farm_type);
        }

        $farms = $query->get()->map(fn ($farm) => [
            'id' => $farm->id,
            'name' => $farm->farm_name,
            'farmer' => $farm->farmer->full_name,
            'farmer_id' => $farm->farmer->id,
            'type' => $farm->farm_type,
            'area' => $farm->formatted_area,
            'area_numeric' => $farm->area_hectares,
            'mapped_area' => $farm->formatted_mapped_area,
            'mapped_area_numeric' => $farm->mapped_area_hectares,
            'area_difference' => $farm->area_difference_label,
            'location_barangay' => $farm->locationBarangay->name,
            'location_barangay_id' => $farm->locationBarangay->id,
            'polygon_coordinates' => $farm->polygon_coordinates,
            'center' => $farm->center_coordinates,
            'crops' => $farm->formatted_current_crops,
            'irrigation' => $farm->irrigation_type,
            'tenure' => $farm->land_tenure,
            'established_year' => $farm->established_year,
        ]);

        return response()->json($farms);
    }

    public function getStatistics()
    {
        $totalFarms = Farm::count();
        // Totals use the registered size, falling back to the map size when none was registered.
        $active = Farm::active()->with('locationBarangay:id,name,code')
            ->get(['id', 'farm_type', 'location_barangay_id', 'area_hectares', 'polygon_coordinates']);
        $sized = $active->filter(fn ($f) => $f->effective_area_hectares);

        return response()->json([
            'total_farms' => $totalFarms,
            'active_farms' => $active->count(),
            'inactive_farms' => $totalFarms - $active->count(),
            'total_area' => round(Farm::totalEffectiveArea($active), 2),
            'average_farm_size' => $sized->isNotEmpty() ? round(Farm::totalEffectiveArea($sized) / $sized->count(), 4) : 0,
            'by_type' => $active->groupBy('farm_type')
                ->map(fn ($farms, $type) => [
                    'farm_type' => $type,
                    'count' => $farms->count(),
                    'total_area' => round(Farm::totalEffectiveArea($farms), 2),
                ])->sortByDesc('count')->values(),
            'by_location_barangay' => $active->groupBy('location_barangay_id')
                ->map(fn ($farms) => [
                    'name' => $farms->first()->locationBarangay?->name,
                    'code' => $farms->first()->locationBarangay?->code,
                    'count' => $farms->count(),
                    'total_area' => round(Farm::totalEffectiveArea($farms), 2),
                ])->sortByDesc('count')->values(),
        ]);
    }

    public function getAllFarmPolygons(Request $request)
    {
        $excludeFarmId = $request->get('exclude_farm_id');

        $farms = Farm::active()
            ->whereNotNull('polygon_coordinates')
            ->when($excludeFarmId, fn ($q) => $q->where('id', '!=', $excludeFarmId))
            ->with('farmer:id,first_name,last_name')
            ->get(['id', 'farm_name', 'farmer_id', 'polygon_coordinates', 'area_hectares'])
            ->map(fn ($farm) => [
                'id' => $farm->id,
                'farm_name' => $farm->farm_name,
                'farmer_name' => $farm->farmer->full_name ?? 'Unknown',
                'area_hectares' => number_format($farm->area_hectares ?? 0, 4),
                'mapped_area_hectares' => $farm->mapped_area_hectares,
                'polygon_coordinates' => $farm->polygon_coordinates,
            ]);

        return response()->json(['success' => true, 'farms' => $farms, 'count' => $farms->count()]);
    }

    public function validatePolygonOverlap(Request $request)
    {
        $coords = $request->polygon_coordinates;
        if (is_string($coords)) {
            $coords = json_decode($coords, true);
        }

        if (empty($coords) || !is_array($coords) || count($coords) < 3) {
            return response()->json([
                'valid' => false,
                'has_overlap' => false,
                'message' => 'Minimum 3 points required.',
            ], 422);
        }

        $overlap = $this->boundary->findOverlappingFarm($coords, $request->exclude_farm_id);

        if ($overlap) {
            return response()->json([
                'valid' => false,
                'has_overlap' => true,
                'message' => "The polygon overlaps with existing farm '{$overlap->farm_name}'.",
            ], 422);
        }

        return response()->json(['valid' => true, 'has_overlap' => false, 'message' => 'No overlap detected.']);
    }

}