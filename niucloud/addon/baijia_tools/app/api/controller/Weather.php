<?php
namespace addon\baijia_tools\app\api\controller;

use addon\baijia_tools\app\service\core\HomeCopy;
use core\base\BaseApiController;
use GuzzleHttp\Client;
use think\facade\Cache;
use think\facade\Db;
use think\Response;

/**
 * Lightweight city weather lookup for Home header.
 * Only whitelisted cities from meituan-cities.json are accepted; both hits (30 min)
 * and failures (5 min) are cached with non-null markers to prevent repeated blocking calls.
 * The response also carries `copy`, the header guide line from HomeCopy (AI via [AI] env, else rules).
 */
class Weather extends BaseApiController
{
    private const DEFAULT_CITY = '上海';
    private const CODES = [
        0 => ['晴天', '☀️'],
        1 => ['晴间多云', '🌤️'],
        2 => ['多云', '⛅'],
        3 => ['阴天', '☁️'],
        45 => ['雾', '🌫️'],
        48 => ['雾凇', '🌫️'],
        51 => ['毛毛雨', '🌦️'],
        53 => ['小雨', '🌦️'],
        55 => ['中雨', '🌧️'],
        61 => ['小雨', '🌧️'],
        63 => ['中雨', '🌧️'],
        65 => ['大雨', '🌧️'],
        71 => ['小雪', '❄️'],
        73 => ['中雪', '❄️'],
        75 => ['大雪', '❄️'],
        80 => ['阵雨', '🌦️'],
        81 => ['阵雨', '🌧️'],
        82 => ['暴雨', '⛈️'],
        95 => ['雷阵雨', '⛈️'],
    ];

    private static ?array $knownCities = null;

    private function resolveCity(string $raw): string
    {
        if (self::$knownCities === null) {
            $rows = json_decode((string)@file_get_contents(dirname(__DIR__, 3) . '/uni-app/lib/meituan-cities.json'), true);
            $map = [];
            foreach (is_array($rows) ? $rows : [] as $row) {
                $name = preg_replace('/市$/u', '', trim((string)($row['name'] ?? '')));
                if ($name !== '') $map[$name] = $name;
            }
            self::$knownCities = $map;
        }
        $normalized = preg_replace('/市$/u', '', trim($raw));
        return self::$knownCities[$normalized] ?? self::DEFAULT_CITY;
    }

    private function lookupCoords(string $city, Client $http): ?array
    {
        try {
            $area = Db::name('sys_area')
                ->where(function ($q) use ($city) {
                    $q->where('shortname', $city)->whereOr('name', $city)->whereOr('name', $city . '市');
                })
                ->whereIn('level', [1, 2, 3])
                ->where('latitude', '<>', '')
                ->where('longitude', '<>', '')
                ->order('level', 'asc')
                ->field('latitude,longitude')
                ->find();
            if (is_array($area) && is_numeric($area['latitude'] ?? null) && is_numeric($area['longitude'] ?? null)) {
                return [(float)$area['latitude'], (float)$area['longitude']];
            }
        } catch (\Throwable $e) {
            // Fall through to remote geocoding if sys_area is unavailable.
        }
        $geo = json_decode((string)$http->get('https://geocoding-api.open-meteo.com/v1/search', [
            'query' => ['name' => $city, 'count' => 1, 'language' => 'zh', 'countryCode' => 'CN', 'format' => 'json']
        ])->getBody(), true);
        $loc = $geo['results'][0] ?? null;
        if ($loc && isset($loc['latitude'], $loc['longitude'])) {
            return [(float)$loc['latitude'], (float)$loc['longitude']];
        }
        return null;
    }

    public function current(): Response
    {
        $city = $this->resolveCity((string)$this->request->param('city', self::DEFAULT_CITY));
        $weather = $this->weather($city);
        $data = $weather ?? ['city' => $city, 'temp' => null, 'text' => '', 'icon' => '☀️'];
        $data['copy'] = HomeCopy::forHome($city, $weather);
        return success($data);
    }

    private function weather(string $city): ?array
    {
        $cacheKey = 'baijia_weather_v4_' . md5($city);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return !empty($cached['ok']) ? $cached['data'] : null;
        }

        $result = null;
        try {
            $http = new Client(['timeout' => 3, 'connect_timeout' => 2]);
            $coords = $this->lookupCoords($city, $http);
            if ($coords !== null) {
                [$lat, $lng] = $coords;
                $w = json_decode((string)$http->get('https://api.open-meteo.com/v1/forecast', [
                    'query' => [
                        'latitude' => $lat,
                        'longitude' => $lng,
                        'current' => 'temperature_2m,weather_code',
                        'timezone' => 'Asia/Shanghai',
                    ]
                ])->getBody(), true);
                $cur = $w['current'] ?? null;
                if ($cur && isset($cur['temperature_2m'])) {
                    $code = (int)($cur['weather_code'] ?? 0);
                    [$text, $icon] = self::CODES[$code] ?? ['多云', '⛅'];
                    $result = [
                        'city' => $city,
                        'temp' => (int)round((float)$cur['temperature_2m']),
                        'text' => $text,
                        'icon' => $icon,
                        'code' => $code,
                    ];
                }
            }
        } catch (\Throwable $e) {
            $result = null;
        }

        Cache::set($cacheKey, $result !== null ? ['ok' => true, 'data' => $result] : ['ok' => false], $result !== null ? 1800 : 300);
        return $result;
    }
}
