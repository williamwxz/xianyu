<?php
// Pure math checks for 在线点餐让利 and 消费积分. Needs no framework: CoreConfigService is only touched by rate()/pointsPerYuan().
namespace app\service\core\sys { if (!class_exists(CoreConfigService::class)) { class CoreConfigService { public function getConfigValue($s, $k) { return []; } public function setConfig($s, $k, $v) {} } } }
namespace core\exception { if (!class_exists(ApiException::class)) { class ApiException extends \RuntimeException {} } }
namespace {
require __DIR__.'/../app/service/core/DiningShare.php';
use addon\baijia_tools\app\service\core\DiningShare;
function same($actual, $expected, $label) {
    if ($actual !== $expected) throw new RuntimeException($label.': unexpected '.json_encode($actual));
}
// Live sample (2026-12-10, 深圳 KFC): official 27.50, channel 15.26.
same(DiningShare::fen('15.26'), 1526, 'string yuan');
same(DiningShare::fen(0), null, 'zero is not a price');
same(DiningShare::fen('abc'), null, 'non-numeric');
same(DiningShare::memberFen(2750, 1526, 0.5), 2138, 'half the gap, discount rounded down');
same(DiningShare::memberFen(2750, 1526, 1.0), 1526, '100% = channel price');
same(DiningShare::memberFen(2750, 1526, 0.0), 2750, '0% = official');
same(DiningShare::memberFen(2750, null, 0.5), 2750, 'no channel price');
same(DiningShare::memberFen(2750, 2750, 0.5), 2750, 'channel not lower');
same(DiningShare::memberFen(2750, 3000, 0.5), 2750, 'channel above official');
same(DiningShare::memberFen(1999, 1000, 0.5), 1500, 'odd gap: member pays the extra fen');
same(DiningShare::memberFen(200, 100, 0.29), 171, '29% of a 1 yuan gap is 29 fen, not a float-floored 28');
same(DiningShare::rate(100000), DiningShare::DEFAULT_RATE, 'default rate when unset');
echo "dining-share ok\n";
}
