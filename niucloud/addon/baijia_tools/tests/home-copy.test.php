<?php
// Run: docker run --rm -v "$PWD":/app -w /app php:8.2-cli php addon/baijia_tools/tests/home-copy.test.php
$GLOBALS['TEST_ENV'] = [];
function env($key, $default = null) { return $GLOBALS['TEST_ENV'][$key] ?? $default; }
require __DIR__ . '/../app/service/core/HomeCopy.php';
use addon\baijia_tools\app\service\core\HomeCopy;

function check(bool $ok, string $msg): void { if (!$ok) throw new RuntimeException($msg); }
function at(string $local): int { return (new DateTimeImmutable($local, new DateTimeZone('Asia/Shanghai')))->getTimestamp(); }

// Solar terms (verified against the published 2026/2027 calendars, incl. the 2026 雨水 exception).
foreach ([
    [2026, 2, 4, '立春'], [2026, 2, 18, '雨水'], [2026, 4, 5, '清明'], [2026, 6, 21, '夏至'],
    [2026, 12, 7, '大雪'], [2026, 12, 22, '冬至'], [2027, 1, 5, '小寒'], [2027, 2, 4, '立春'],
    [2027, 2, 19, '雨水'], [2027, 4, 5, '清明'], [2027, 12, 22, '冬至'],
] as [$y, $m, $d, $name]) {
    check(HomeCopy::solarTerm($y, $m, $d) === $name, "solar term $y-$m-$d expected $name");
}
check(HomeCopy::solarTerm(2026, 2, 19) === null, '2026-02-19 is not 雨水');

// Buckets in Beijing time regardless of server TZ.
$buckets = ['07:30' => 'breakfast', '12:00' => 'lunch', '15:00' => 'tea', '19:00' => 'dinner', '22:30' => 'night', '02:00' => 'late'];
foreach ($buckets as $hm => $want) {
    check(HomeCopy::context('上海', null, at("2026-12-10 $hm"))['bucket'] === $want, "bucket $hm");
}

// Festivals: today and upcoming within 3 days.
$c = HomeCopy::context('北京', null, at('2026-09-25 19:00'));
check($c['festival'] === ['name' => '中秋节', 'days' => 0], 'mid-autumn today');
check(str_contains(HomeCopy::fallback($c), '中秋'), 'fallback mentions 中秋');
$c = HomeCopy::context('北京', null, at('2026-12-22 12:00'));
check($c['festival']['name'] === '冬至', 'winter solstice');
$c = HomeCopy::context('北京', null, at('2027-02-03 12:00'));
check($c['festival'] === ['name' => '除夕', 'days' => 2], 'new year eve in 2 days');

// Fallback: deterministic, length-capped, varies by city, weather-aware.
$rain = ['code' => 63, 'temp' => 12, 'text' => '中雨'];
$a = HomeCopy::fallback(HomeCopy::context('成都', $rain, at('2026-12-10 12:05')));
$b = HomeCopy::fallback(HomeCopy::context('成都', $rain, at('2026-12-10 13:40')));
check($a === $b, 'stable within bucket');
$seen = [];
foreach (['上海', '北京', '成都', '乌鲁木齐', '呼和浩特', '西双版纳', '广州', '深圳', '杭州', '武汉'] as $city) {
    foreach (['08:00', '12:00', '15:00', '19:00', '22:00', '03:00'] as $hm) {
        foreach ([null, $rain, ['code' => 0, 'temp' => 34, 'text' => '晴天'], ['code' => 73, 'temp' => -3, 'text' => '中雪']] as $w) {
            $line = HomeCopy::fallback(HomeCopy::context($city, $w, at("2026-12-10 $hm")));
            check($line !== '' && mb_strlen($line) <= HomeCopy::MAX_LEN, "fallback length: $line");
            $seen[$line] = true;
        }
    }
}
check(count($seen) >= 25, 'fallback pool should vary, got ' . count($seen));

// Sanitizer.
check(HomeCopy::sanitize("“雨天窝着看场电影🎬。”\n第二行") === '雨天窝着看场电影', 'strip quotes/emoji/newline/punct');
check(HomeCopy::sanitize('文案：冬至吃顿热饺子！') === '冬至吃顿热饺子', 'strip prefix');
check(HomeCopy::sanitize('今天星巴克咖啡只要9.9元快来抢购吧') === null, 'reject prices');
check(HomeCopy::sanitize('这是一句明显超过十六个字限制的非常长的首页文案提示') === null, 'reject too long');
check(HomeCopy::sanitize('免费看电影') === null, 'reject free promises');

// AI config + prompt + injected transport.
check(HomeCopy::aiConfig() === null, 'AI disabled without env');
$GLOBALS['TEST_ENV'] = ['AI.BASE_URL' => 'https://api.example.com/v1/', 'AI.API_KEY' => 'sk-test', 'AI.MODEL' => 'm'];
$cfg = HomeCopy::aiConfig();
check($cfg['url'] === 'https://api.example.com/v1/chat/completions' && $cfg['timeout'] == 3, 'AI config');
$ctx = HomeCopy::context('杭州', ['code' => 61, 'temp' => 8, 'text' => '小雨'], at('2026-12-22 18:30'));
$msgs = HomeCopy::prompt($ctx);
foreach (['杭州', '晚餐', '小雨', '8°C', '冬至'] as $needle) check(str_contains($msgs[1]['content'], $needle), "prompt has $needle");
$captured = null;
$out = HomeCopy::aiCopy($ctx, $cfg, function ($url, $headers, $body, $timeout) use (&$captured) {
    $captured = [$url, $headers, $body, $timeout];
    return ['choices' => [['message' => ['content' => '"冬至雨夜，来碗热汤面😋"']]]];
});
check($out === '冬至雨夜，来碗热汤面', 'AI output sanitized: ' . var_export($out, true));
check($captured[1]['Authorization'] === 'Bearer sk-test' && $captured[2]['model'] === 'm' && $captured[3] == 3.0, 'request shape');
check(HomeCopy::aiCopy($ctx, $cfg, fn() => throw new RuntimeException('timeout')) === null, 'AI failure -> null');
check(HomeCopy::aiCopy($ctx, $cfg, fn() => ['choices' => [['message' => ['content' => '全场5折限时抢购']]]]) === null, 'AI price -> null');

echo "PASS home copy: solar terms, festivals, buckets, fallback pool, sanitizer, AI request\n";
