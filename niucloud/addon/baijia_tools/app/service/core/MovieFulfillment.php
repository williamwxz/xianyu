<?php
namespace addon\baijia_tools\app\service\core;

class MovieFulfillment extends NativeOrderFulfillment
{
    protected const TABLE = 'baijia_movie_order';
    protected const REFUND_REASON = '影票未出票';
    protected const GATEWAY = MovieGateway::class;
    protected const CREATE_METHOD = 'ordercreate';
    protected const GROWTH_TYPE = 'baijia_movie_order';
    protected const GROWTH_LABEL = '电影票购票成长值';
    protected const POINT_TYPE = 'baijia_movie_point';
    protected const POINT_LABEL = '电影票购票赠送积分';
    public const TRADE = 'baijia_movie';
    public const LABELS = ['quoted'=>'待确认付款','expired'=>'报价已过期','payment_check'=>'报价已到期，正在核对付款','paying'=>'等待微信支付确认','submitting'=>'正在核对出票结果',
        'pending'=>'出票中','issued'=>'已出票','refund'=>'退款处理中','refunded'=>'已原路退款','review'=>'商户核实中'];

    private static function strings($value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value,true);
            $value = is_array($decoded) ? $decoded : [$value];
        }
        return array_values(array_filter(is_array($value) ? $value : [],static fn($v)=>is_string($v) && $v !== ''));
    }

    public static function result(array $order, array $params): array
    {
        foreach (['third_orderid','uid'] as $field) {
            if ((string)($order[$field] ?? '') !== $params[$field]) return ['state'=>'review','tickets'=>null];
        }
        if ((string)($order['showid'] ?? '') !== $params['showId'] || empty($order['orderid'])) return ['state'=>'review','tickets'=>null];
        $status = (int)($order['status'] ?? 0);
        if ($status === 10) return ['state'=>'refund','tickets'=>null];
        if (in_array($status,[1,2,3],true)) return ['state'=>'pending','tickets'=>null];
        if (!in_array($status,[4,5],true)) return ['state'=>'review','tickets'=>null];
        $ticket = [];
        foreach (['ticketcode','ticketimage','realseat'] as $key) {
            $ticket[$key] = self::strings($order['ticket'][$key] ?? null) ?: self::strings($order[$key] ?? null);
        }
        $ticket['ticketimage'] = array_values(array_filter($ticket['ticketimage'],static fn($url)=>str_starts_with($url,'https://')));
        if (!$ticket['ticketcode'] && !$ticket['ticketimage']) return ['state'=>'pending','tickets'=>null];
        return ['state'=>'issued','tickets'=>json_encode($ticket,JSON_THROW_ON_ERROR)];
    }

}
