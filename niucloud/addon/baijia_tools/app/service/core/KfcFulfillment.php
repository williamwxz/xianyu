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
            ? $gateway->quoteBrand($pf, $params['storeId'], $goods)
            : $gateway->quote($params['storeId'], $goods);
        return $quote['fen'] === (int)$row['amount_fen'];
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
        $code = trim((string)($order['takeCode'] ?? ''));
        if ($code === '' || !in_array($status,['2','3','4'],true)) return ['state'=>'pending','tickets'=>null];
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
        $tickets = ['ticketcode'=>[$code]];
        $images = array_values(array_unique($images));
        if ($images) $tickets['ticketimage'] = $images;
        return ['state'=>'issued','tickets'=>json_encode($tickets,JSON_THROW_ON_ERROR)];
    }
}
