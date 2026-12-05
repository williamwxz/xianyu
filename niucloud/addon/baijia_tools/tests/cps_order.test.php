<?php
// Standalone checks for order normalization and rebate rules; no framework required.
require __DIR__ . '/../app/service/core/CpsOrderNormalizer.php';
require __DIR__ . '/../app/service/core/ReferralCommission.php';
use addon\baijia_tools\app\service\core\CpsOrderNormalizer as N;
use addon\baijia_tools\app\service\core\ReferralCommission as R;
function check($value, $message) { if (!$value) throw new RuntimeException($message); }

check(N::parseSid('s100000m12') === [100000, 12, 0], 'member sid');
check(N::parseSid('s100000g') === [100000, 0, 0], 'guest sid');
check(N::parseSid('s100000m12d3') === [100000, 12, 3] && N::parseSid('s100000gd3') === [100000, 0, 3], 'shop entry sid');
check(N::parseSid('test') === [0, 0, 0] && N::parseSid('s1m2x') === [0, 0, 0] && N::parseSid('') === [0, 0, 0]
    && N::parseSid("s1m2\n") === [0, 0, 0] && N::parseSid('s1m2d') === [0, 0, 0] && N::parseSid('s1d2') === [0, 0, 0], 'foreign sid ignored');

// 聚推客: 1.00 commission × 0.8 net × 50% = 0.40, rounded down
$j = N::jtk(['order_sn' => 'A1', 'sid' => 's100000m7', 'status' => 3, 'jtk_share_fee' => '1.00', 'pay_price' => '20', 'order_title' => '外卖', 'act_name' => '美团外卖', 'pay_time' => '2026-11-10 12:00:00', 'modified_time' => '2026-11-11 08:00:00'], 0.5);
check($j['site_id'] === 100000 && $j['member_id'] === 7 && $j['shop_id'] === 0 && $j['status'] === N::SETTLED, 'jtk mapped');
check(N::jtk(['order_sn' => 'A2', 'sid' => 's100000m7d4', 'status' => 1], 0.5)['shop_id'] === 4, 'shop entry kept per order');
check(abs($j['member_commission'] - 0.40) < 1e-9, 'jtk rebate');
check($j['pay_time'] === strtotime('2026-11-10 12:00:00'), 'jtk time');
check(abs(N::memberCommission('jtk', 0.37, 0.5) - 0.14) < 1e-9, 'rounds down, never overpays');
check(N::memberCommission('meituan', 5, 2.0) === 5.0 && N::memberCommission('meituan', 5, -1) === 0.0, 'rate clamped');
check(N::jtk(['status' => 3], 0.5) === null, 'missing order number rejected');

// 美团: status 6 settled; refunds reduce commission; 4/5 invalid with zero rebate
$m = N::meituan(['orderId' => '9', 'sid' => 's100000m7', 'status' => '6', 'profit' => '3.00', 'refundProfit' => '1.00', 'payPrice' => '50', 'productName' => '套餐', 'payTime' => 1762900000, 'updateTime' => 1762990000000], 0.5);
check($m['status'] === N::SETTLED && abs($m['commission'] - 2.0) < 1e-9 && abs($m['member_commission'] - 1.0) < 1e-9, 'meituan settled');
check($m['upstream_update_time'] === 1762990000, 'millisecond timestamps normalized');
$inv = N::meituan(['orderId' => '10', 'sid' => 's100000m7', 'status' => '5', 'profit' => '3'], 0.5);
check($inv['status'] === N::INVALID && $inv['member_commission'] == 0, 'risk-controlled order pays nothing');
$guest = N::meituan(['orderId' => '11', 'sid' => 's100000g', 'status' => '6', 'profit' => '3'], 0.5);
check($guest['member_id'] === 0 && $guest['member_commission'] == 0, 'guest orders earn nothing');

// crediting state machine: delta moves what is still paid toward the target
check(R::delta(N::SETTLED, 0, 0, '4.00') === 4.0, 'settled → credit');
check(R::delta(N::SETTLED, 1, '4.00', '4.00') === 0.0, 'no double credit');
check(R::delta(N::SETTLED, 1, '1.00', '0.75') === -0.25, 'lower commission → reverse the difference');
check(R::delta(N::INVALID, 1, '4.00', '0') === -4.0, 'invalid after credit → reverse what is paid');
check(R::delta(N::INVALID, 2, '4.00', '0') === -4.0 && R::delta(N::SETTLED, 2, '4.00', '9') === -4.0, 'an outstanding reversal is retried, never re-credited');
check(R::delta(N::INVALID, 2, '0', '0') == 0.0, 'reverse only once');
check(R::delta(N::PAID, 0, 0, '4.00') === 0.0 && R::delta(N::INVALID, 0, 0, '0') == 0.0, 'unsettled or never paid: nothing moves');

// approved split: direct 5%, second level an extra 1% of the same commission (not taken from the 5%)
check(R::RATE === 0.05 && R::LEVEL2_RATE === 0.01 && R::SHOP_RATE === 0.20, 'released rates are 5% / 1% / 20%');
check(R::split('20.00', true, true, R::LEVEL2_RATE) === [1.0, 0.2], '5% + 1% on top');
check(R::split('10.00', false, true, R::LEVEL2_RATE) === [0.0, 0.0], 'no direct inviter, no second level');
check(R::split('10.00', true, false, R::LEVEL2_RATE) === [0.5, 0.0], 'no upline: only the direct 5%');
check(R::split('10.00', true, true, 0.0) === [0.5, 0.0], 'order attributed before release (rate 0) gets no second level');
check(R::split('3.37', true, true, R::LEVEL2_RATE) === [0.16, 0.03], 'both levels round down to a cent');
check(R::split('0.01', true, true, R::LEVEL2_RATE) === [0.0, 0.0] && R::amount('3.37') === 0.16, 'tiny commission pays nothing');
// shop: 20% of confirmed net income less rebate and both referral rewards actually payable
check(R::shop('18.00', '10.00', '1.00', '0.20', R::SHOP_RATE) === 1.36, 'worked example 18.00-10.00-1.00-0.20=6.80 -> 1.36');
check(R::shop('18.00', '0', '0', '0', R::SHOP_RATE) === 3.6, 'no buyer, no inviters: 20% of the whole net');
check(R::shop('11.20', '10.00', '1.00', '0.20', R::SHOP_RATE) === 0.0, 'zero remainder pays nothing');
check(R::shop('8.00', '10.00', '1.00', '0.20', R::SHOP_RATE) === 0.0, 'negative remainder pays nothing');
check(R::shop('0.04', '0', '0', '0', R::SHOP_RATE) === 0.0 && R::shop('3.33', '0', '0', '0', R::SHOP_RATE) === 0.66, 'shop rounds down to a cent');
check(R::shop('18.00', '10.00', '1.00', '0.20', 0.0) === 0.0, 'shop attributed before release (rate 0) gets nothing');
echo "CPS order checks passed\n";
