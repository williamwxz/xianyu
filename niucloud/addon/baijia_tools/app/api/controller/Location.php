<?php
namespace addon\baijia_tools\app\api\controller;

use core\base\BaseApiController;
use think\facade\Cache;
use think\facade\Db;
use think\Response;

/**
 * Resolve GPS (gcj02) coordinates to the nearest supported city in meituan-cities.json
 * using local sys_area coordinates so city detection never depends on external map keys.
 */
class Location extends BaseApiController
{
    private const MAX_DISTANCE_KM = 500.0;
    private static ?array $meituanCities = null;

    public static function loadMeituanCities(): array
    {
        if (self::$meituanCities === null) {
            $raw = json_decode((string)@file_get_contents(dirname(__DIR__, 3) . '/uni-app/lib/meituan-cities.json'), true);
            self::$meituanCities = is_array($raw) ? $raw : [];
        }
        return self::$meituanCities;
    }

    private static function normalizeCityName(string $name): string
    {
        $trimmed = trim($name);
        if ($trimmed === '') return '';
        return preg_replace('/(?:市|地区|盟|自治州)$/u', '', $trimmed) ?: $trimmed;
    }

    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);
        return 6371.0 * 2 * asin(min(1.0, sqrt($a)));
    }

    /**
     * Pure matcher: find the closest sys_area row that corresponds to a city in meituan-cities.json.
     */
    public static function nearestCity(float $lat, float $lng, array $areas, array $meituanCities): ?array
    {
        $byExact = [];
        $byNorm = [];
        foreach ($meituanCities as $c) {
            $id = (string)($c['id'] ?? '');
            $name = trim((string)($c['name'] ?? ''));
            if ($id === '' || $name === '') continue;
            $entry = [
                'id' => $id,
                'name' => $name,
                'province' => trim((string)($c['province'] ?? '')),
            ];
            $byExact[$name] = $entry;
            $norm = self::normalizeCityName($name);
            if ($norm !== '' && !isset($byNorm[$norm])) $byNorm[$norm] = $entry;
        }

        $best = null;
        $bestDist = INF;
        foreach ($areas as $area) {
            $aLat = $area['latitude'] ?? null;
            $aLng = $area['longitude'] ?? null;
            if (!is_numeric($aLat) || !is_numeric($aLng)) continue;
            $fLat = (float)$aLat;
            $fLng = (float)$aLng;
            if ($fLat == 0.0 && $fLng == 0.0) continue;

            $name = trim((string)($area['name'] ?? ''));
            $short = trim((string)($area['shortname'] ?? ''));
            $matched = $byExact[$name]
                ?? ($short !== '' ? ($byExact[$short] ?? $byExact[$short . '市'] ?? null) : null)
                ?? $byNorm[self::normalizeCityName($name)]
                ?? ($short !== '' ? ($byNorm[self::normalizeCityName($short)] ?? null) : null);
            if (!$matched) continue;

            $dist = self::distanceKm($lat, $lng, $fLat, $fLng);
            if ($dist < $bestDist) {
                $bestDist = $dist;
                $best = $matched + ['distance_km' => round($dist, 1)];
            }
        }

        if ($best === null || $bestDist > self::MAX_DISTANCE_KM) return null;
        return $best;
    }

    private function loadAreaCities(): array
    {
        return Cache::remember('baijia_sys_area_cities_v1', static function () {
            try {
                return Db::name('sys_area')
                    ->whereIn('level', [1, 2])
                    ->where('latitude', '<>', '')
                    ->where('longitude', '<>', '')
                    ->field('name,shortname,latitude,longitude,level')
                    ->select()
                    ->toArray();
            } catch (\Throwable $e) {
                return [];
            }
        }, 86400);
    }

    public function city(): Response
    {
        $latRaw = $this->request->param('lat', '');
        $lngRaw = $this->request->param('lng', '');
        if (!is_numeric($latRaw) || !is_numeric($lngRaw)) {
            return success(['city' => null]);
        }
        $lat = (float)$latRaw;
        $lng = (float)$lngRaw;
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
            return success(['city' => null]);
        }

        // Quantize to ~2 km grid for cache reuse across nearby users.
        $gridKey = 'baijia_loc_city_v1_' . round($lat / 0.02) . '_' . round($lng / 0.02);
        $cached = Cache::get($gridKey);
        if (is_array($cached) && array_key_exists('city', $cached)) {
            return success($cached);
        }

        $city = self::nearestCity($lat, $lng, $this->loadAreaCities(), self::loadMeituanCities());
        $payload = ['city' => $city];
        Cache::set($gridKey, $payload, $city ? 3600 : 300);
        return success($payload);
    }
}
