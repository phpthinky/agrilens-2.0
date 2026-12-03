<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Farm extends Model
{
    protected $fillable = [
        'farmer_id', 'location_barangay_id', 'farm_name', 'farm_address', 'description',
        'polygon_coordinates', 'manual_latitude', 'manual_longitude',
        'display_latitude', 'display_longitude', 'location_source', 'location_notes',
        'area_hectares', 'farm_type', 'land_tenure', 'irrigation_type', 'slope_category',
        'elevation_meters', 'current_crops', 'established_year', 'is_active', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'polygon_coordinates' => 'array',
            'display_latitude' => 'decimal:8',
            'display_longitude' => 'decimal:8',
            'area_hectares' => 'decimal:4',
            'is_active' => 'boolean',
            'established_year' => 'integer',
        ];
    }

    /** Trim and collapse spaces so "Arizala  Farm " and "Arizala Farm" count as the same name. */
    public static function cleanName(?string $name): string
    {
        return preg_replace('/\s+/u', ' ', trim((string) $name));
    }

    /** The farm already using this name (ignoring case and spacing), if any. */
    public static function withSameName(string $name, ?int $ignoreId = null): ?self
    {
        return static::query()
            ->whereRaw('LOWER(TRIM(farm_name)) = ?', [mb_strtolower(static::cleanName($name))])
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->with('farmer')
            ->first();
    }

    /**
     * Next free lettered name: "Arizala Farm" -> "Arizala Farm A", "Arizala Farm B", ...
     * A trailing letter or number already typed is replaced, so "Arizala Farm A" -> "Arizala Farm B".
     */
    public static function suggestName(string $name, ?int $ignoreId = null): string
    {
        $base = preg_replace('/\s+([A-Za-z]|\d+)$/', '', static::cleanName($name)) ?: static::cleanName($name);
        foreach (range('A', 'Z') as $letter) {
            if (!static::withSameName("{$base} {$letter}", $ignoreId)) {
                return "{$base} {$letter}";
            }
        }
        for ($n = 27; ; $n++) {
            if (!static::withSameName("{$base} {$n}", $ignoreId)) {
                return "{$base} {$n}";
            }
        }
    }

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    public function locationBarangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class, 'location_barangay_id');
    }

    public function soilSamples(): HasMany
    {
        return $this->hasMany(SoilSample::class);
    }

    public function testAssignments(): HasMany
    {
        return $this->hasMany(SoilTestAssignment::class);
    }

    /** Registered size: what the farmer declared (title, tax declaration). Never derived from the map. */
    public function getFormattedAreaAttribute(): string
    {
        return $this->area_hectares ? number_format((float) $this->area_hectares, 4) . ' ha' : 'N/A';
    }

    /** Smallest boundary accepted as a real farm (10 m²); FarmController rejects anything smaller. */
    public const MIN_MAPPED_AREA_HA = 0.001;

    /** Map-calculated size from the GPS boundary; always computed so it can't go stale. */
    public function getMappedAreaHectaresAttribute(): ?float
    {
        $area = $this->calculateAreaFromPolygon();
        return $area >= self::MIN_MAPPED_AREA_HA ? $area : null;
    }

    /** Size used for totals: the registered size, or the map size when none was registered. */
    public function getEffectiveAreaHectaresAttribute(): ?float
    {
        $registered = (float) $this->area_hectares;
        return $registered > 0 ? $registered : $this->mapped_area_hectares;
    }

    /** Sum of effective sizes; computed in PHP because the map size isn't a database column. */
    public static function totalEffectiveArea(iterable $farms): float
    {
        $total = 0.0;
        foreach ($farms as $farm) {
            $total += $farm->effective_area_hectares ?? 0;
        }
        return round($total, 4);
    }

    public function getFormattedMappedAreaAttribute(): string
    {
        if ($this->mapped_area_hectares) {
            return number_format($this->mapped_area_hectares, 4) . ' ha';
        }
        return count($this->polygon_coordinates ?? []) >= 3 ? 'Boundary too small' : 'No boundary';
    }

    /** e.g. "Map is 2.1% smaller than registered"; null when either size is missing. */
    public function getAreaDifferenceLabelAttribute(): ?string
    {
        $pct = $this->area_difference_percentage;
        if ($pct === null) {
            return null;
        }
        if (abs($pct) < 0.05) {
            return 'Map matches registered size';
        }

        return sprintf('Map is %s%% %s than registered', number_format(abs($pct), 1), $pct < 0 ? 'smaller' : 'larger');
    }

    /** Bootstrap colour for the difference: within 10% is normal GPS/survey variation. */
    public function getAreaDifferenceColorAttribute(): string
    {
        $pct = abs($this->area_difference_percentage ?? 0);
        return $pct <= 10 ? 'success' : ($pct <= 25 ? 'warning' : 'danger');
    }

    public function getCenterCoordinatesAttribute(): ?array
    {
        if (!$this->display_latitude || !$this->display_longitude) {
            return null;
        }

        return [
            'lat' => (float) $this->display_latitude,
            'lng' => (float) $this->display_longitude,
        ];
    }

    public function getCurrentCropsListAttribute(): array
    {
        if (empty($this->current_crops)) {
            return [];
        }

        if (json_decode($this->current_crops)) {
            return json_decode($this->current_crops, true);
        }

        return array_filter(array_map('trim', explode(',', $this->current_crops)));
    }

    public function getFormattedCurrentCropsAttribute(): string
    {
        $crops = $this->current_crops_list;
        return empty($crops) ? 'None specified' : implode(', ', $crops);
    }

    public function getFarmAgeAttribute(): ?int
    {
        return $this->established_year ? now()->year - $this->established_year : null;
    }

    public function getIsCrossBoundaryAttribute(): bool
    {
        return $this->farmer->barangay_id !== $this->location_barangay_id;
    }

    public function getFormattedAddressAttribute(): string
    {
        return $this->farm_address ?: 'No address specified';
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByFarmer($query, $farmerId)
    {
        return $query->where('farmer_id', $farmerId);
    }

    public function scopeByLocationBarangay($query, $barangayId)
    {
        return $query->where('location_barangay_id', $barangayId);
    }

    public function scopeSearch($query, $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->where('farm_name', 'like', "%{$term}%")
              ->orWhere('farm_address', 'like', "%{$term}%")
              ->orWhere('description', 'like', "%{$term}%")
              ->orWhere('current_crops', 'like', "%{$term}%")
              ->orWhereHas('farmer', function ($sq) use ($term) {
                  $sq->where('first_name', 'like', "%{$term}%")
                     ->orWhere('last_name', 'like', "%{$term}%");
              });
        });
    }

    /**
     * Geodesic polygon area in hectares (the spherical formula Leaflet.draw uses).
     * The farm form runs the same formula in JS, so both sides agree to the 4th decimal.
     */
    public function calculateAreaFromPolygon(): ?float
    {
        $points = array_values($this->polygon_coordinates ?? []);
        $n = count($points);
        if ($n < 3) {
            return null;
        }

        $radius = 6378137;
        $sum = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $p1 = $points[$i];
            $p2 = $points[($i + 1) % $n];
            $sum += deg2rad($p2['lng'] - $p1['lng'])
                * (2 + sin(deg2rad($p1['lat'])) + sin(deg2rad($p2['lat'])));
        }

        return round(abs($sum * $radius * $radius / 2) / 10000, 4);
    }

    public function calculateCenterPoint(): ?array
    {
        if (empty($this->polygon_coordinates)) {
            return null;
        }

        $totalLat = 0;
        $totalLng = 0;
        $count = count($this->polygon_coordinates);

        foreach ($this->polygon_coordinates as $coord) {
            $totalLat += $coord['lat'];
            $totalLng += $coord['lng'];
        }

        return [
            'lat' => round($totalLat / $count, 8),
            'lng' => round($totalLng / $count, 8),
        ];
    }

    public function validateWithinMunicipalityBounds(): bool
    {
        if (!$this->display_latitude || !$this->display_longitude) {
            return false;
        }

        $north = env('FARM_NORTH_BOUND');
        $south = env('FARM_SOUTH_BOUND');
        $east = env('FARM_EAST_BOUND');
        $west = env('FARM_WEST_BOUND');

        if ($north === null || $south === null || $east === null || $west === null) {
            return true;
        }

        return $this->display_latitude >= $south && $this->display_latitude <= $north
            && $this->display_longitude >= $west && $this->display_longitude <= $east;
    }

    /** Signed: negative when the mapped boundary is smaller than the registered size. */
    public function getAreaDifferencePercentageAttribute(): ?float
    {
        $registered = (float) $this->area_hectares;
        $mapped = $this->mapped_area_hectares;
        if ($registered <= 0 || !$mapped) {
            return null;
        }

        return round(($mapped - $registered) / $registered * 100, 1);
    }

    public function getSoilSamplesCountAttribute(): int
    {
        return $this->soilSamples()->count();
    }

    public function getLatestSoilSampleAttribute(): ?SoilSample
    {
        return $this->soilSamples()->latest('sample_date')->first();
    }
}
