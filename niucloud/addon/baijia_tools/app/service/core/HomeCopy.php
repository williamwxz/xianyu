<?php
namespace addon\baijia_tools\app\service\core;

use GuzzleHttp\Client;
use think\facade\Cache;

/**
 * Home header guide copy (`小雪 ｜ 冷到想涮锅`), generated per city / time bucket /
 * festival or solar term / weather.
 *
 * Operators: AI copy is optional. Configure in niucloud root `.env` (never in the repo):
 *   [AI]
 *   BASE_URL = https://api.deepseek.com/v1          ; any OpenAI-compatible base, e.g.
 *                                                    ; https://dashscope.aliyuncs.com/compatible-mode/v1
 *   API_KEY  = <secret>
 *   MODEL    = deepseek-chat                         ; or qwen-turbo / qwen-plus (use a fast non-reasoning model)
 *   TIMEOUT  = 3                                     ; optional, seconds (1-5)
 * When any of BASE_URL/API_KEY/MODEL is empty, or the call fails / returns unusable text,
 * the rule-based generator below is used. See addon HOME-COPY.md.
 */
class HomeCopy
{
    public const MAX_LEN = 16;
    private const TZ = 'Asia/Shanghai';
    private const AI_TTL = 5400;   // 1.5h per (city, date, bucket, weather code)
    private const FAIL_TTL = 600;  // rule copy cached 10 min after an AI failure to avoid hammering

    /** Lunar-calendar festivals (verified dates), Y-m-d => name. Extend yearly. */
    private const LUNAR = [
        '2026-01-26' => '腊八', '2026-02-16' => '除夕', '2026-02-17' => '春节', '2026-03-03' => '元宵节',
        '2026-06-19' => '端午节', '2026-08-19' => '七夕', '2026-09-25' => '中秋节', '2026-10-18' => '重阳节',
        '2027-01-15' => '腊八', '2027-02-05' => '除夕', '2027-02-06' => '春节', '2027-02-20' => '元宵节',
        '2027-06-09' => '端午节', '2027-08-08' => '七夕', '2027-09-15' => '中秋节', '2027-10-08' => '重阳节',
    ];
    private const FIXED = [
        '01-01' => '元旦', '02-14' => '情人节', '03-08' => '妇女节', '05-01' => '劳动节', '05-04' => '青年节',
        '05-20' => '520', '06-01' => '儿童节', '10-01' => '国庆节', '11-11' => '双11',
        '12-24' => '平安夜', '12-25' => '圣诞节', '12-31' => '跨年夜',
    ];
    /** 21st-century solar term constants, [month, C]; day = floor(Y*0.2422 + C) - floor(L/4). */
    private const TERMS = [
        ['小寒', 1, 5.4055], ['大寒', 1, 20.12], ['立春', 2, 3.87], ['雨水', 2, 18.73],
        ['惊蛰', 3, 5.63], ['春分', 3, 20.646], ['清明', 4, 4.81], ['谷雨', 4, 20.1],
        ['立夏', 5, 5.52], ['小满', 5, 21.04], ['芒种', 6, 5.678], ['夏至', 6, 21.37],
        ['小暑', 7, 7.108], ['大暑', 7, 22.83], ['立秋', 8, 7.5], ['处暑', 8, 23.13],
        ['白露', 9, 7.646], ['秋分', 9, 23.042], ['寒露', 10, 8.318], ['霜降', 10, 23.438],
        ['立冬', 11, 7.438], ['小雪', 11, 22.36], ['大雪', 12, 7.18], ['冬至', 12, 21.94],
    ];
    /** Known exceptions to the formula within 2000-2099: "Y-term" => day offset. */
    private const TERM_FIX = [
        '2002-立秋' => 1, '2008-小满' => 1, '2016-小暑' => 1, '2019-小寒' => -1, '2026-雨水' => -1,
        '2082-大寒' => 1, '2084-春分' => 1, '2089-霜降' => 1, '2089-立冬' => 1,
    ];

    public static function now(?int $ts = null): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('@' . ($ts ?? time())))->setTimezone(new \DateTimeZone(self::TZ));
    }

    /** @return array{0:string,1:string} [key, label] */
    public static function bucket(\DateTimeImmutable $t): array
    {
        $h = (int)$t->format('G');
        if ($h < 5) return ['late', '深夜'];
        if ($h < 10) return ['breakfast', '早餐时间'];
        if ($h < 14) return ['lunch', '午餐时间'];
        if ($h < 17) return ['tea', '下午茶时间'];
        if ($h < 21) return ['dinner', '晚餐时间'];
        return ['night', '夜宵时间'];
    }

    public static function solarTerm(int $y, int $m, int $d): ?string
    {
        if ($y < 2000 || $y > 2099) return null;
        $yy = $y % 100;
        foreach (self::TERMS as [$name, $month, $c]) {
            if ($month !== $m) continue;
            $l = $month <= 2 ? $yy - 1 : $yy; // 小寒/大寒/立春/雨水 use the previous year's leap count
            $day = (int)floor($yy * 0.2422 + $c) - intdiv(max($l, 0), 4) + (self::TERM_FIX[$y . '-' . $name] ?? 0);
            if ($day === $d) return $name;
        }
        return null;
    }

    public static function festivalOn(\DateTimeImmutable $t): ?string
    {
        return self::LUNAR[$t->format('Y-m-d')] ?? self::FIXED[$t->format('m-d')]
            ?? self::solarTerm((int)$t->format('Y'), (int)$t->format('n'), (int)$t->format('j'));
    }

    /** Festival/solar term today; else the nearest festival, then solar term, within the next 3 days. */
    public static function festival(\DateTimeImmutable $t): ?array
    {
        $today = self::festivalOn($t);
        if ($today !== null) return ['name' => $today, 'days' => 0];
        $term = null;
        for ($i = 1; $i <= 3; $i++) {
            $d = $t->modify("+{$i} day");
            $name = self::LUNAR[$d->format('Y-m-d')] ?? self::FIXED[$d->format('m-d')] ?? null;
            if ($name !== null) return ['name' => $name, 'days' => $i];
            $term = $term ?? (($s = self::solarTerm((int)$d->format('Y'), (int)$d->format('n'), (int)$d->format('j'))) ? ['name' => $s, 'days' => $i] : null);
        }
        return $term;
    }

    public static function weatherKind(?int $code, ?int $temp): string
    {
        if ($code === null) return 'none';
        if ($code >= 95) return 'storm';
        if ($code >= 71 && $code <= 77) return 'snow';
        if ($code >= 51) return 'rain';
        if ($temp !== null && $temp >= 30) return 'hot';
        if ($temp !== null && $temp <= 5) return 'cold';
        if ($code >= 2) return 'cloudy';
        return 'sunny';
    }

    /** Build the context once; used for cache key, prompt and fallback. */
    public static function context(string $city, ?array $weather, ?int $ts = null): array
    {
        $t = self::now($ts);
        [$bucket, $bucketLabel] = self::bucket($t);
        $code = isset($weather['code']) ? (int)$weather['code'] : null;
        $temp = isset($weather['temp']) && $weather['temp'] !== null ? (int)$weather['temp'] : null;
        $w = (int)$t->format('N');
        return [
            'city' => $city,
            'date' => $t->format('Y-m-d'),
            'weekday' => ['', '周一', '周二', '周三', '周四', '周五', '周六', '周日'][$w],
            'weekend' => $w >= 6,
            'bucket' => $bucket,
            'bucket_label' => $bucketLabel,
            'festival' => self::festival($t),
            'code' => $code,
            'temp' => $temp,
            'weather_text' => (string)($weather['text'] ?? ''),
            'kind' => self::weatherKind($code, $temp),
        ];
    }

    public static function prompt(array $c): array
    {
        $facts = ["城市：{$c['city']}", "时间：{$c['date']} {$c['weekday']}" . ($c['weekend'] ? '（周末）' : '') . "，{$c['bucket_label']}"];
        if ($c['weather_text'] !== '') $facts[] = "天气：{$c['weather_text']}" . ($c['temp'] !== null ? "，{$c['temp']}°C" : '');
        if ($c['festival']) {
            $f = $c['festival'];
            $facts[] = $f['days'] === 0 ? "今天是：{$f['name']}" : "{$f['days']}天后是：{$f['name']}";
        }
        $system = '你是省钱生活App“的确省”的首页文案助手。App提供肯德基、麦当劳、星巴克、奈雪、必胜客优惠点餐，电影票，霸王餐，美团到店团购。'
            . '根据用户所在城市、时段、节日节气和天气，写一句首页天气旁的小提示。'
            . '要求：中文，不超过' . self::MAX_LEN . '个字；温暖口语、贴合当下场景，与吃饭、喝咖啡奶茶、看电影或省钱相关；'
            . '不要出现任何价格、金额、折扣数字或“最低”“免费”等承诺；不要编造活动；不要表情符号、引号、标点结尾；只输出这一句。';
        return [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => implode("\n", $facts)],
        ];
    }

    /** Clean model output; returns null when unusable (too long, price-like, empty). */
    public static function sanitize(?string $raw): ?string
    {
        if ($raw === null) return null;
        $s = trim(preg_split('/\R/u', trim($raw))[0] ?? '');
        $s = preg_replace('/^(文案|提示|输出)\s*[:：]\s*/u', '', $s);
        // Keep CJK, latin letters, digits and a few CJK punctuation marks; drops emoji/quotes/symbols.
        $s = preg_replace('/(?![，、！？～·])[\p{P}\p{S}]/u', '', $s); // \p{Han} also matches some CJK punctuation
        $s = preg_replace('/[^\p{Han}A-Za-z0-9，、！？～· ]/u', '', $s);
        $s = trim(preg_replace('/\s+/u', ' ', $s));
        $s = preg_replace('/[，、！？～·\s]+$/u', '', $s);
        if ($s === '' || mb_strlen($s) < 3 || mb_strlen($s) > self::MAX_LEN) return null;
        if (preg_match('/\d+\s*(元|块|折|%)|免费|最低|0元/u', $s)) return null;
        return $s;
    }

    /** Deterministic pick so the line is stable for a city within a date + bucket. */
    private static function pick(array $pool, string $seed): string
    {
        return $pool[crc32($seed) % count($pool)];
    }

    public static function fallback(array $c): string
    {
        $city = $c['city'];
        $seed = $c['date'] . '|' . $city . '|' . $c['bucket'];
        $candidates = [];
        $f = $c['festival'];
        if ($f && $f['days'] === 0) {
            $n = $f['name'];
            $candidates = in_array($n, ['除夕', '春节', '元宵节', '中秋节', '平安夜', '圣诞节', '跨年夜', '元旦', '七夕', '情人节', '520'], true)
                ? ["{$n}快乐，吃顿好的", "{$n}约上人看场电影", "{$n}，好吃的安排上", "{$n}快乐，省心又省钱"]
                : ["今日{$n}，吃点好的", "{$n}到了，犒劳下自己", "{$n}，来杯热饮吧", "{$n}也要好好吃饭"];
        } elseif ($f && in_array($f['name'], ['除夕', '春节', '中秋节', '国庆节', '圣诞节', '跨年夜', '七夕', '情人节', '端午节'], true)) {
            $candidates = ["{$f['name']}快到了，先囤券", "离{$f['name']}还有{$f['days']}天", "{$f['name']}聚餐提前看看"];
        }
        if (!$candidates) {
            $byKind = [
                'rain' => ['下雨天外卖到店都划算', '雨天窝着看场电影', '下雨也要吃顿好的', '雨天来杯热饮暖暖'],
                'snow' => ['下雪了，冷到想涮锅', '雪天来杯热拿铁', '下雪天适合吃顿热乎的'],
                'storm' => ['雷雨天少出门，先点餐', '雨大别跑远，就近吃'],
                'hot' => ['天热来杯冰饮续命', '热到只想吹空调看电影', '高温天，冰奶茶走起'],
                'cold' => ['天冷了，来点热乎的', '降温了，热饮暖暖手', '冷天吃顿热乎的'],
                'sunny' => ['天气好，出门探探店', '好天气配好吃的', '阳光正好，约饭走起'],
                'cloudy' => ['多云天，适合看电影', '不晒不热，出门吃饭', '天气刚好，约个饭'],
                'none' => [],
            ];
            $byBucket = [
                'breakfast' => ['早餐吃好一天不慌', '早八先来杯咖啡', '早餐别凑合', '{city}早安，先吃早饭'],
                'lunch' => ['午饭吃点好的', '午餐不将就', '工作再忙也要吃饭', '{city}午饭吃什么'],
                'tea' => ['下午茶续命时间', '三点了，来杯奶茶', '下午犯困来杯咖啡', '{city}下午茶走起'],
                'dinner' => $c['weekend']
                    ? ['周末晚上看场电影', '周末晚餐吃顿好的', '周末约饭别犹豫']
                    : ['下班了，晚饭吃好点', '晚饭先领券再点', '今晚吃点好的', '{city}晚饭吃什么'],
                'night' => ['夜宵时间到', '饿了就吃个夜宵', '夜里来点暖胃的', '睡前看场电影'],
                'late' => ['夜深了，早点休息', '熬夜也别饿着', '深夜饿了吃点热的'],
            ];
            $bucketPool = $byBucket[$c['bucket']];
            if ($c['weekend'] && $c['bucket'] !== 'dinner') $bucketPool[] = '周末吃点好的';
            $kindPool = in_array($c['bucket'], ['late'], true) ? [] : $byKind[$c['kind']];
            // Weather-specific lines weigh more when the weather is notable.
            $candidates = in_array($c['kind'], ['rain', 'snow', 'storm', 'hot', 'cold'], true)
                ? array_merge($kindPool, $kindPool, $bucketPool)
                : array_merge($kindPool, $bucketPool);
        }
        $lines = [];
        foreach ($candidates as $line) {
            $line = str_replace('{city}', $city, $line);
            if (mb_strlen($line) <= self::MAX_LEN) $lines[] = $line;
        }
        return $lines ? self::pick($lines, $seed) : '天天都能省';
    }

    public static function aiConfig(): ?array
    {
        $base = trim((string)env('AI.BASE_URL', ''));
        $key = trim((string)env('AI.API_KEY', ''));
        $model = trim((string)env('AI.MODEL', ''));
        if ($base === '' || $key === '' || $model === '') return null;
        $url = preg_match('#/chat/completions/?$#', $base) ? $base : rtrim($base, '/') . '/chat/completions';
        $timeout = (float)env('AI.TIMEOUT', 3);
        return ['url' => $url, 'key' => $key, 'model' => $model, 'timeout' => min(max($timeout, 1), 5)];
    }

    /**
     * Ask the model; $post(url, headers, body, timeout) => decoded JSON array (injectable for tests).
     * Never logs or returns the key.
     */
    public static function aiCopy(array $c, array $cfg, ?callable $post = null): ?string
    {
        $post = $post ?? static function (string $url, array $headers, array $body, float $timeout): ?array {
            $http = new Client(['timeout' => $timeout, 'connect_timeout' => min(2, $timeout), 'http_errors' => false]);
            $res = $http->post($url, ['headers' => $headers, 'json' => $body]);
            if ($res->getStatusCode() !== 200) return null;
            $json = json_decode((string)$res->getBody(), true);
            return is_array($json) ? $json : null;
        };
        try {
            $json = $post($cfg['url'], [
                'Authorization' => 'Bearer ' . $cfg['key'],
                'Content-Type' => 'application/json',
            ], [
                'model' => $cfg['model'],
                'messages' => self::prompt($c),
                'temperature' => 0.9,
                'max_tokens' => 60,
                'stream' => false,
            ], (float)$cfg['timeout']);
        } catch (\Throwable $e) {
            return null;
        }
        $text = $json['choices'][0]['message']['content'] ?? null;
        return is_string($text) ? self::sanitize($text) : null;
    }

    /** Entry point for the weather endpoint. */
    public static function forHome(string $city, ?array $weather, ?int $ts = null): string
    {
        $c = self::context($city, $weather, $ts);
        $cfg = self::aiConfig();
        if ($cfg === null) return self::fallback($c);

        $key = 'baijia_home_copy_v1_' . md5(implode('|', [$city, $c['date'], $c['bucket'], $c['code'] ?? 'na', $cfg['model']]));
        try {
            $hit = Cache::get($key);
            if (is_string($hit) && $hit !== '') return $hit;
        } catch (\Throwable $e) {
            // Cache unavailable: still serve copy.
        }
        $copy = self::aiCopy($c, $cfg);
        $ttl = self::AI_TTL;
        if ($copy === null) {
            $copy = self::fallback($c);
            $ttl = self::FAIL_TTL;
        }
        try {
            Cache::set($key, $copy, $ttl);
        } catch (\Throwable $e) {
        }
        return $copy;
    }
}
