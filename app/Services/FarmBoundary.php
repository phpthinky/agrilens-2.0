<?php

namespace App\Services;

use App\Models\Farm;
use Illuminate\Validation\ValidationException;

/**
 * Farm boundary rules shared by the web farm form (FarmController) and the field app
 * (Api\FarmBoundaryController): point validation, approximate-location detection and overlap.
 * The browser copy of these checks lives in resources/views/farms/_form.blade.php and the
 * app's in BoundaryGeometry.kt; keep all three in step.
 */
class FarmBoundary
{
    /**
     * Decodes and checks the boundary sent by the farm form. Rejects malformed points and
     * boundaries with no real area (e.g. every point captured from the same GPS fix).
     */
    public function normalize(mixed $raw): ?array
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return null;
        }

        $fail = fn (string $message) => throw ValidationException::withMessages(['polygon_coordinates' => $message]);
        $points = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($points)) {
            $fail('The farm boundary could not be read. Clear the points and add them again.');
        }

        $clean = [];
        foreach (array_values($points) as $p) {
            if (!is_array($p)) {
                $fail('The farm boundary contains an invalid GPS point. Clear the points and add them again.');
            }
            $lat = $p['lat'] ?? null;
            $lng = $p['lng'] ?? null;
            if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
                $fail('The farm boundary contains an invalid GPS point. Clear the points and add them again.');
            }
            $point = [
                'lat' => (float) $lat,
                'lng' => (float) $lng,
                'source' => ($p['source'] ?? null) === 'manual' ? 'manual' : 'live',
            ];
            if (isset($p['accuracy']) && is_numeric($p['accuracy'])) {
                $point['accuracy'] = round((float) $p['accuracy'], 1);
            }
            if (isset($p['samples']) && is_numeric($p['samples'])) {
                $point['samples'] = (int) $p['samples']; // GPS readings averaged by the field app
            }
            $clean[] = $point;
        }

        if (count($clean) < 3) {
            $fail('A farm boundary needs at least 3 GPS points.');
        }

        foreach ($clean as $i => $point) {
            if (self::isApproximateLocation($point['lat'], $point['lng'])) {
                $fail('Point ' . ($i + 1) . ' is an approximate phone location (about 1 km), not a GPS reading. '
                    . 'Turn on precise location and capture the boundary again.');
            }
        }

        if ($this->selfIntersects($clean)) {
            $fail('The boundary lines cross each other. Capture the corners in order as you walk around the farm edge.');
        }

        $area = (new Farm(['polygon_coordinates' => $clean]))->calculateAreaFromPolygon();
        if ($area < Farm::MIN_MAPPED_AREA_HA) {
            $fail('The boundary points are on almost the same spot, so the boundary has no real area. Capture each corner of the farm again.');
        }

        return $clean;
    }

    /** Android "approximate location" snaps to a 1/111° grid; mirrors isApproximateLocation() in farms/_form. */
    public static function isApproximateLocation(float $lat, float $lng): bool
    {
        $a = $lat * 111;
        $b = $lng * 111 * cos(deg2rad($lat));
        return abs($a - round($a)) < 1e-6 && abs($b - round($b)) < 1e-6;
    }


    /** Non-adjacent edges crossing = a "bow-tie" boundary (corners out of walking order). */
    public function selfIntersects(array $points): bool
    {
        $n = count($points);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 2; $j < $n; $j++) {
                if ($i === 0 && $j === $n - 1) {
                    continue; // these two edges share point 0
                }
                if ($this->lineSegmentsIntersect($points[$i], $points[($i + 1) % $n], $points[$j], $points[($j + 1) % $n])) {
                    return true;
                }
            }
        }

        return false;
    }

    public function findOverlappingFarm(array $newPolygon, ?int $excludeFarmId = null): ?Farm
    {
        $existingFarms = Farm::active()
            ->whereNotNull('polygon_coordinates')
            ->when($excludeFarmId, fn ($q) => $q->where('id', '!=', $excludeFarmId))
            ->get();

        foreach ($existingFarms as $farm) {
            if (count($farm->polygon_coordinates ?? []) < 3) {
                continue;
            }
            if ($this->polygonsOverlap($newPolygon, $farm->polygon_coordinates)) {
                return $farm;
            }
        }

        return null;
    }

    private function polygonsOverlap(array $poly1, array $poly2): bool
    {
        foreach ($poly1 as $point) {
            if ($this->pointInPolygon($point, $poly2)) {
                return true;
            }
        }
        foreach ($poly2 as $point) {
            if ($this->pointInPolygon($point, $poly1)) {
                return true;
            }
        }

        $n1 = count($poly1);
        $n2 = count($poly2);
        for ($i = 0; $i < $n1; $i++) {
            $p1 = $poly1[$i];
            $p2 = $poly1[($i + 1) % $n1];
            for ($j = 0; $j < $n2; $j++) {
                $p3 = $poly2[$j];
                $p4 = $poly2[($j + 1) % $n2];
                if ($this->lineSegmentsIntersect($p1, $p2, $p3, $p4)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function pointInPolygon(array $point, array $polygon): bool
    {
        $x = $point['lat'];
        $y = $point['lng'];
        $inside = false;
        $n = count($polygon);

        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            $xi = $polygon[$i]['lat'];
            $yi = $polygon[$i]['lng'];
            $xj = $polygon[$j]['lat'];
            $yj = $polygon[$j]['lng'];

            $intersect = (($yi > $y) !== ($yj > $y))
                && ($x < ($xj - $xi) * ($y - $yi) / ($yj - $yi) + $xi);

            if ($intersect) {
                $inside = !$inside;
            }
        }

        return $inside;
    }

    private function lineSegmentsIntersect(array $p1, array $p2, array $p3, array $p4): bool
    {
        $denominator = (($p4['lng'] - $p3['lng']) * ($p2['lat'] - $p1['lat']))
                     - (($p4['lat'] - $p3['lat']) * ($p2['lng'] - $p1['lng']));

        if ($denominator == 0) {
            return false;
        }

        $ua = ((($p4['lat'] - $p3['lat']) * ($p1['lng'] - $p3['lng']))
             - (($p4['lng'] - $p3['lng']) * ($p1['lat'] - $p3['lat']))) / $denominator;

        $ub = ((($p2['lat'] - $p1['lat']) * ($p1['lng'] - $p3['lng']))
             - (($p2['lng'] - $p1['lng']) * ($p1['lat'] - $p3['lat']))) / $denominator;

        return ($ua >= 0 && $ua <= 1 && $ub >= 0 && $ub <= 1);
    }
}
