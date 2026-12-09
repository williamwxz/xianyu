<?php
namespace addon\baijia_tools\app\service\core;

use app\service\core\sys\CoreConfigService;
use app\service\core\weapp\CoreWeappService;
use think\facade\Db;
use think\facade\Log;

/**
 * WeChat Mini Program subscribe notifications for native dining orders.
 *
 * Config stored in sys_config under key BAIJIA_DINING_SUBSCRIBE:
 * {
 *   "paid_tmpl_id": "...",
 *   "paid_fields": { "store": "thing1", "amount": "amount2", "sn": "character_string3", "time": "time4", "tip": "thing5" },
 *   "pickup_tmpl_id": "...",
 *   "pickup_fields": { "store": "thing1", "code": "character_string2", "sn": "character_string3", "tip": "thing4" },
 *   "state": "formal" // optional: formal | trial | developer
 * }
 */
class DiningNotifyService
{
    public const CONFIG_KEY = 'BAIJIA_DINING_SUBSCRIBE';
    private const BRAND_NAMES = [
        'kfc' => '肯德基',
        'mdl' => '麦当劳',
        'xbk' => '星巴克',
        'nx' => '奈雪的茶',
        'bsk' => '必胜客',
    ];
    private const VALID_STATES = ['formal', 'trial', 'developer'];

    public function getConfig(int $siteId): array
    {
        if ($siteId <= 0) return [];
        try {
            $raw = (new CoreConfigService())->getConfigValue($siteId, self::CONFIG_KEY);
            return is_array($raw) ? $raw : [];
        } catch (\Throwable $e) {
            Log::warning(sprintf('DiningNotify config read failed [%s]: %s', $e->getCode(), get_class($e)));
            return [];
        }
    }

    /**
     * Public template IDs to pass to wx.requestSubscribeMessage (max 3 per WeChat spec).
     */
    public function publicTmplIds(int $siteId): array
    {
        $cfg = $this->getConfig($siteId);
        $ids = [];
        foreach (['paid_tmpl_id', 'pickup_tmpl_id'] as $key) {
            $id = trim((string)($cfg[$key] ?? ''));
            if ($id !== '' && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        return array_slice($ids, 0, 3);
    }

    public function notifyPaid(array $row, array $payload): bool
    {
        $siteId = (int)($row['site_id'] ?? 0);
        $cfg = $this->getConfig($siteId);
        $tmplId = trim((string)($cfg['paid_tmpl_id'] ?? ''));
        $fieldMap = is_array($cfg['paid_fields'] ?? null) ? $cfg['paid_fields'] : [];
        if ($tmplId === '' || empty($fieldMap)) return false;

        $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];
        $pf = (string)($params['pf'] ?? 'kfc');
        $brand = self::BRAND_NAMES[$pf] ?? '在线点餐';
        $storeName = trim((string)($params['storeName'] ?? '')) ?: $brand;
        $summary = trim((string)($payload['summary'] ?? '')) ?: ($brand . '餐品');
        $amount = '¥' . number_format(((int)($row['amount_fen'] ?? 0)) / 100, 2, '.', '');
        $sn = (string)($row['sn'] ?? '');
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Shanghai')))->format('Y-m-d H:i:s');

        $values = [
            'brand' => $brand,
            'store' => $storeName,
            'goods' => $summary,
            'amount' => $amount,
            'sn' => $sn,
            'time' => $now,
            'status' => '已付款',
            'tip' => '正在出餐，出码后微信通知',
        ];
        return $this->sendToMember($siteId, (int)($row['member_id'] ?? 0), $sn, $tmplId, $fieldMap, $values, $cfg);
    }

    public function notifyIssued(array $row, array $payload, string $pickupCode): bool
    {
        $siteId = (int)($row['site_id'] ?? 0);
        $cfg = $this->getConfig($siteId);
        $tmplId = trim((string)($cfg['pickup_tmpl_id'] ?? ''));
        $fieldMap = is_array($cfg['pickup_fields'] ?? null) ? $cfg['pickup_fields'] : [];
        if ($tmplId === '' || empty($fieldMap) || trim($pickupCode) === '') return false;

        $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];
        $pf = (string)($params['pf'] ?? 'kfc');
        $brand = self::BRAND_NAMES[$pf] ?? '在线点餐';
        $storeName = trim((string)($params['storeName'] ?? '')) ?: $brand;
        $summary = trim((string)($payload['summary'] ?? '')) ?: ($brand . '餐品');
        $amount = '¥' . number_format(((int)($row['amount_fen'] ?? 0)) / 100, 2, '.', '');
        $sn = (string)($row['sn'] ?? '');
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Shanghai')))->format('Y-m-d H:i:s');

        $values = [
            'brand' => $brand,
            'store' => $storeName,
            'goods' => $summary,
            'amount' => $amount,
            'code' => trim($pickupCode),
            'sn' => $sn,
            'time' => $now,
            'status' => '待取餐',
            'tip' => '点此查看取餐码及二维码',
        ];
        return $this->sendToMember($siteId, (int)($row['member_id'] ?? 0), $sn, $tmplId, $fieldMap, $values, $cfg);
    }

    public static function formatFieldValue(string $weappKey, string $raw): string
    {
        $val = trim(preg_replace('/[\r\n\t]+/u', ' ', $raw) ?? '');
        if (str_starts_with($weappKey, 'character_string')) {
            $clean = preg_replace('/[^A-Za-z0-9\-_#*.]/', '', $val) ?? '';
            return substr($clean !== '' ? $clean : '0', 0, 32);
        }
        if (str_starts_with($weappKey, 'number')) {
            $clean = preg_replace('/[^0-9]/', '', $val) ?? '';
            return substr($clean !== '' ? $clean : '0', 0, 32);
        }
        if (str_starts_with($weappKey, 'short_thing')) {
            $v = mb_substr($val !== '' ? $val : '点餐', 0, 5, 'UTF-8');
            return $v !== '' ? $v : '点餐';
        }
        if (str_starts_with($weappKey, 'phrase')) {
            $clean = preg_replace('/[^\x{4e00}-\x{9fa5}]/u', '', $val) ?? '';
            return mb_substr($clean !== '' ? $clean : '待取餐', 0, 5, 'UTF-8');
        }
        if (str_starts_with($weappKey, 'thing')) {
            $v = mb_substr($val !== '' ? $val : '在线点餐', 0, 20, 'UTF-8');
            return $v !== '' ? $v : '在线点餐';
        }
        if (str_starts_with($weappKey, 'amount')) {
            return $val !== '' ? mb_substr($val, 0, 16, 'UTF-8') : '¥0.00';
        }
        return mb_substr($val, 0, 32, 'UTF-8');
    }

    private function sendToMember(
        int $siteId,
        int $memberId,
        string $sn,
        string $tmplId,
        array $fieldMap,
        array $values,
        array $cfg
    ): bool {
        if ($siteId <= 0 || $memberId <= 0 || $sn === '') return false;
        try {
            $openid = trim((string)Db::name('member')
                ->where(['site_id' => $siteId, 'member_id' => $memberId])
                ->value('weapp_openid'));
            if ($openid === '') return false;

            $data = [];
            foreach ($fieldMap as $slot => $weappKey) {
                $k = trim((string)$weappKey);
                if ($k === '' || !isset($values[$slot])) continue;
                $data[$k] = ['value' => self::formatFieldValue($k, (string)$values[$slot])];
            }
            if (empty($data)) return false;

            $body = [
                'template_id' => $tmplId,
                'touser' => $openid,
                'page' => 'addon/baijia_tools/pages/dining/order?sn=' . rawurlencode($sn),
                'data' => $data,
            ];
            $mpState = trim((string)($cfg['state'] ?? ''));
            if (in_array($mpState, self::VALID_STATES, true)) {
                $body['miniprogram_state'] = $mpState;
            }

            $res = CoreWeappService::appApiClient($siteId)->postJson('cgi-bin/message/subscribe/send', $body);
            $arr = $res->toArray();
            $errcode = (int)($arr['errcode'] ?? -1);
            if ($errcode === 0) {
                return true;
            }
            Log::warning(sprintf(
                'DiningNotify send skipped sn=%s errcode=%d errmsg=%s',
                $sn,
                $errcode,
                substr((string)($arr['errmsg'] ?? ''), 0, 120)
            ));
            return false;
        } catch (\Throwable $e) {
            Log::warning(sprintf('DiningNotify send failed sn=%s [%s]: %s', $sn, $e->getCode(), get_class($e)));
            return false;
        }
    }
}
