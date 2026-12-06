<?php
namespace addon\baijia_tools\app\api\controller;

use core\base\BaseApiController;
use GuzzleHttp\Client;
use think\facade\Cache;
use think\Response;

/**
 * Lightweight city weather lookup for Home header (cached 30 min per city).
 */
class Weather extends BaseApiController
{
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

    public function current(): Response
    {
        $city = trim((string)$this->request->param('city', '上海'));
        $city = preg_replace('/市$/u', '', $city) ?: '上海';
        $cacheKey = 'baijia_weather_v1_' . md5($city);
        $data = Cache::remember($cacheKey, function () use ($city) {
            try {
                $http = new Client(['timeout' => 5, 'connect_timeout' => 3]);
                $geo = json_decode((string)$http->get('https://geocoding-api.open-meteo.com/v1/search', [
                    'query' => ['name' => $city, 'count' => 1, 'language' => 'zh', 'format' => 'json']
                ])->getBody(), true);
                $loc = $geo['results'][0] ?? null;
                if (!$loc) return null;
                $w = json_decode((string)$http->get('https://api.open-meteo.com/v1/forecast', [
                    'query' => [
                        'latitude' => $loc['latitude'],
                        'longitude' => $loc['longitude'],
                        'current' => 'temperature_2m,weather_code',
                        'timezone' => 'Asia/Shanghai',
                    ]
                ])->getBody(), true);
                $cur = $w['current'] ?? null;
                if (!$cur || !isset($cur['temperature_2m'])) return null;
                $code = (int)($cur['weather_code'] ?? 0);
                [$text, $icon] = self::CODES[$code] ?? ['多云', '⛅'];
                return [
                    'city' => $city,
                    'temp' => (int)round((float)$cur['temperature_2m']),
                    'text' => $text,
                    'icon' => $icon,
                ];
            } catch (\Throwable $e) {
                return null;
            }
        }, 1800);

        return success($data ?: ['city' => $city, 'temp' => null, 'text' => '', 'icon' => '☀️']);
    }
}
