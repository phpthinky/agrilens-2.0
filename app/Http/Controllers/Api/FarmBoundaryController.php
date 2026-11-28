<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Farm;
use App\Services\FarmBoundary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Field app boundary mapping: technicians walk the farm, capture corners with the phone's
 * GPS (works offline, saved as a draft on the phone) and upload the boundary when they have signal.
 */
class FarmBoundaryController extends Controller
{
    public function __construct(private readonly FarmBoundary $boundary)
    {
    }

    public function show(Request $request, Farm $farm): JsonResponse
    {
        $this->authorise($request, $farm);

        return response()->json(['farm' => $this->transform($farm)]);
    }

    public function update(Request $request, Farm $farm): JsonResponse
    {
        $this->authorise($request, $farm);
        $request->validate([
            'polygon_coordinates' => 'required|array|min:3',
            'base_updated_at' => 'nullable|string',
        ]);

        // A draft captured offline may be based on an older boundary: don't silently overwrite
        // a change made on the website meanwhile unless the technician confirms (force).
        $base = $request->input('base_updated_at');
        if ($base && !$request->boolean('force') && $farm->updated_at?->toIso8601String() !== $base) {
            return response()->json([
                'message' => 'This farm was changed on the website after you opened it on the phone.',
                'farm' => $this->transform($farm),
            ], 409);
        }

        $points = $this->boundary->normalize($request->input('polygon_coordinates'));

        if ($overlap = $this->boundary->findOverlappingFarm($points, $farm->id)) {
            return response()->json([
                'message' => "The boundary overlaps with farm '{$overlap->farm_name}'. Check the corners and capture again.",
                'errors' => ['polygon_coordinates' => ["Overlaps with farm '{$overlap->farm_name}'."]],
            ], 422);
        }

        $center = (new Farm(['polygon_coordinates' => $points]))->calculateCenterPoint();
        $farm->update([
            'polygon_coordinates' => $points,
            'display_latitude' => $center['lat'],
            'display_longitude' => $center['lng'],
            'location_source' => collect($points)->every(fn ($p) => $p['source'] === 'manual') ? 'manual' : 'live',
        ]);

        return response()->json(['farm' => $this->transform($farm->fresh())]);
    }

    private function authorise(Request $request, Farm $farm): void
    {
        $user = $request->user();
        abort_unless(
            $user->isAdmin() || in_array($farm->location_barangay_id, $user->getAccessibleBarangayIds()),
            403,
            'You are not assigned to this farm\'s barangay.'
        );
    }

    private function transform(Farm $farm): array
    {
        $farm->loadMissing(['farmer', 'locationBarangay']);

        return [
            'id' => $farm->id,
            'name' => $farm->farm_name,
            'farmer_name' => $farm->farmer?->full_name,
            'barangay' => $farm->locationBarangay?->name,
            'area_hectares' => $farm->area_hectares,
            'mapped_area_hectares' => $farm->mapped_area_hectares,
            'polygon_coordinates' => array_values($farm->polygon_coordinates ?? []),
            'updated_at' => $farm->updated_at?->toIso8601String(),
        ];
    }
}
