<?php
namespace addon\baijia_tools\app\service\core;

use think\facade\Db;

class KfcFulfillment extends NativeOrderFulfillment
{
    public const TRADE = 'baijia_kfc';
    protected const TABLE = 'baijia_kfc_order';
    protected const REFUND_REASON = '在线点餐未完成出餐';
    protected const GATEWAY = KfcGateway::class;
    protected const CREATE_METHOD = 'orderpay';
    protected const PENDING_LIMIT = 7200;
    protected const GROWTH_TYPE = 'baijia_dining_order';
    protected const GROWTH_LABEL = '在线点餐成长值';
    protected const POINT_TYPE = 'baijia_dining_point';
    protected const POINT_LABEL = '在线点餐赠送积分';
    public const LABELS = ['quoted'=>'待确认付款','expired'=>'报价已过期','payment_check'=>'正在核对付款','paying'=>'等待微信支付确认',
        'submitting'=>'正在核对下单结果','pending'=>'等待取餐码','issued'=>'已出取餐码','refund'=>'退款处理中','refunded'=>'已原路退款','review'=>'商户核实中'];

    protected function orderGateway(int $site, array $payload): NativeTradeGateway
    {
        return KfcSupply::gateway($site,$payload);
    }

    protected function priceStillValid(NativeTradeGateway $gateway, array $row, array $params): bool
    {
        $goods = json_decode($params['goods'],true,512,JSON_THROW_ON_ERROR);
        $pf = (string)($params['pf'] ?? 'kfc');
        $quote = $gateway instanceof KfcGateway && $pf !== 'kfc'
            ? $gateway->quoteBrand($pf, $params['storeId'], $goods, ($params['packFlag'] ?? '1') === '0')
            : $gateway->quote($params['storeId'], $goods);
        // A 让利 order charged the member less than the supplier total; compare to the supplier figure.
        $payload = json_decode((string)($row['payload'] ?? ''), true);
        $expected = is_array($payload) && isset($payload['supplier_fen']) ? (int)$payload['supplier_fen'] : (int)$row['amount_fen'];
        return $quote['fen'] === $expected;
    }

    protected function onOrderPaid(array $row, array $payload): void
    {
        if (!empty($payload['notified_paid_at'])) return;
        if ((new DiningNotifyService())->notifyPaid($row, $payload)) {
            $payload['notified_paid_at'] = time();
            Db::name(self::TABLE)->where('id', $row['id'])->update([
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            ]);
        }
    }

    protected function onOrderIssued(array $row, array $payload, array $result): void
    {
        if (!empty($payload['notified_issued_at'])) return;
        $tickets = json_decode((string)($result['tickets'] ?? ''), true) ?: [];
        $code = trim((string)($tickets['ticketcode'][0] ?? ''));
        if ($code === '') return;
        if ((new DiningNotifyService())->notifyIssued($row, $payload, $code)) {
            $payload['notified_issued_at'] = time();
            Db::name(self::TABLE)->where('id', $row['id'])->update([
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            ]);
        }
    }

    private static function codes($value): array
    {
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') return [];
            if ($trimmed[0] === '[') {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) $value = $decoded;
                else return [$trimmed];
            } else {
                return [$trimmed];
            }
        } elseif (is_int($value) || is_float($value)) {
            return [(string)$value];
        }
        if (!is_array($value)) return [];
        $out = [];
        foreach ($value as $item) {
            if (is_string($item) || is_int($item) || is_float($item)) {
                $s = trim((string)$item);
                if ($s !== '') $out[] = $s;
            } elseif (is_array($item)) {
                foreach (self::codes($item) as $nested) $out[] = $nested;
            }
        }
        return array_values(array_unique($out));
    }

    public static function result(array $order, array $params): array
    {
        $review = ['state'=>'review','tickets'=>null];
        foreach (['third_orderid','uid','storeId','pf'] as $field) {
            if ((string)($order[$field] ?? '') !== $params[$field]) return $review;
        }
        if (empty($order['orderid'])) return $review;
        $status = (string)($order['status'] ?? '');
        if (in_array($status,['5','10'],true)) return ['state'=>'refund','tickets'=>null];
        if ((float)($order['returnprice'] ?? 0)>0 || (int)($order['returnCount'] ?? 0)>0) return $review;
        if (!in_array($status,['0','1','2','3','4'],true)) return $review;
        $codes = self::codes($order['takeCode'] ?? null);
        if (!$codes || !in_array($status,['2','3','4'],true)) return ['state'=>'pending','tickets'=>null];
        $images = [];
        foreach (['qrCode','qrCodeUrl','qrcode','qrcodeUrl','takeCodeImg','takeCodeUrl','codeImg','ticketimage'] as $imgKey) {
            $raw = $order[$imgKey] ?? null;
            if (is_string($raw)) {
                $url = trim($raw);
                if ($url !== '' && preg_match('#^https?://#i', $url)) $images[] = $url;
            } elseif (is_array($raw)) {
                foreach ($raw as $item) {
                    $url = is_string($item) ? trim($item) : '';
                    if ($url !== '' && preg_match('#^https?://#i', $url)) $images[] = $url;
                }
            }
        }
        $tickets = ['ticketcode'=>$codes];
        $images = array_values(array_unique($images));
        if ($images) $tickets['ticketimage'] = $images;
        return ['state'=>'issued','tickets'=>json_encode($tickets,JSON_THROW_ON_ERROR)];
    }
}
