<?php
require __DIR__.'/../app/service/core/NativeOrderFulfillment.php';
require __DIR__.'/../app/service/core/KfcFulfillment.php';
require __DIR__.'/../app/service/core/DiningNotifyService.php';

use addon\baijia_tools\app\service\core\DiningNotifyService;
use addon\baijia_tools\app\service\core\KfcFulfillment;

function assertSameVal($actual, $expected, string $label = ''): void {
    if ($actual !== $expected) {
        throw new RuntimeException(($label ? "[$label] " : '') . 'Expected ' . json_encode($expected, JSON_UNESCAPED_UNICODE) . ', got ' . json_encode($actual, JSON_UNESCAPED_UNICODE));
    }
}

// 1. WeChat subscribe field formatters
assertSameVal(mb_strlen(DiningNotifyService::formatFieldValue('thing1', '肯德基深圳南山科技园万象天地超级无敌长门店名称'), 'UTF-8'), 20, 'thing max 20');
assertSameVal(DiningNotifyService::formatFieldValue('thing2', ''), '在线点餐', 'thing empty fallback');
assertSameVal(DiningNotifyService::formatFieldValue('character_string3', 'A-123 取餐!'), 'A-123', 'character_string sanitize');
assertSameVal(DiningNotifyService::formatFieldValue('number4', 'No. 0987'), '0987', 'number sanitize');
assertSameVal(DiningNotifyService::formatFieldValue('phrase5', '已出餐123!'), '已出餐', 'phrase Chinese only');
assertSameVal(DiningNotifyService::formatFieldValue('amount6', '¥29.90'), '¥29.90', 'amount keep');

// 2. KfcFulfillment::result extracts pickup code and optional supplier QR URLs
$params = ['third_orderid' => 'KF001', 'uid' => 'u1', 'storeId' => 's1', 'pf' => 'mdl'];
$base = ['third_orderid' => 'KF001', 'uid' => 'u1', 'storeId' => 's1', 'pf' => 'mdl', 'orderid' => 'ord1', 'status' => '3', 'takeCode' => 'B456'];

$noQr = KfcFulfillment::result($base, $params);
assertSameVal($noQr['state'], 'issued', 'issued without qr');
assertSameVal(json_decode($noQr['tickets'], true), ['ticketcode' => ['B456']], 'ticketcode only');

$withQr = KfcFulfillment::result($base + ['qrCodeUrl' => 'https://cdn.example.com/qr1.png', 'codeImg' => 'https://cdn.example.com/qr1.png', 'takeCodeImg' => 'javascript:alert(1)'], $params);
assertSameVal($withQr['state'], 'issued', 'issued with qr');
assertSameVal(json_decode($withQr['tickets'], true), [
    'ticketcode' => ['B456'],
    'ticketimage' => ['https://cdn.example.com/qr1.png'],
], 'deduped safe https qr only');

assertSameVal(KfcFulfillment::result(['takeCode' => ''] + $base, $params)['state'], 'pending', 'empty code is pending');
assertSameVal(KfcFulfillment::result(['status' => '5'] + $base, $params)['state'], 'refund', 'status 5 is refund');

echo "PASS dining notify formatters & kfc fulfillment QR extraction\n";
