<?php
namespace addon\baijia_tools\app\service\api;

use addon\baijia_tools\app\service\core\NativeSavings;
use addon\baijia_tools\app\service\core\MovieGateway;
use addon\baijia_tools\app\service\core\MovieFulfillment;
use core\exception\ApiException;

class MovieOrderService extends NativeOrderService
{
    protected const TABLE = 'baijia_movie_order';
    protected const GATEWAY = MovieGateway::class;
    protected const TRADE = MovieFulfillment::TRADE;
    protected const DESCRIPTION = '的确省电影票';

    public function seats(array $args): array
    {
        return (new MovieGateway($this->site_id))->seating($args['cinema'], $args['film'], $args['show']);
    }

    public function checkout(array $args): array
    {
        if (!preg_match('/^1\d{10}$/D', $args['phone'])) throw new ApiException('请填写有效的取票手机号');
        if (!preg_match('/^[A-Za-z0-9_-]{16,48}$/D', $args['request_key'])) throw new ApiException('请重新确认订单');
        $key = $args['request_key'];
        $existing = $this->mine()->where('request_key', $key)->find();
        if ($existing) return $this->view($existing);
        $ids = $args['seats'];
        if (!is_array($ids) || count($ids) > 100 || count(array_filter($ids,'is_string')) !== count($ids)) throw new ApiException('座位信息有误');
        $quote = (new MovieGateway($this->site_id))->quote($args['cinema'], $args['film'], $args['show'], $ids);
        if ((int)$args['amount_fen'] !== $quote['fen']) throw new ApiException('票价已更新，请返回刷新座位图');
        $sn = 'BQ' . bin2hex(random_bytes(12));
        $info = $quote['show'];
        $params = $quote['params'] + ['third_orderid'=>$sn, 'uid'=>$this->uid(), 'phone'=>$args['phone'], 'acceptChangeSeat'=>'0',
            'cinemaInfo'=>json_encode([$info['cinema'],$info['hall'],$info['version'],$info['time'],'',$info['film'],'','',''], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)];
        $origFen = max((int)$quote['fen'], (int)($info['market_fen'] ?? 0) * count($ids));
        $savedFen = max(0, $origFen - (int)$quote['fen']);
        $growthPoints = MovieFulfillment::calcGrowthPoints((int)$quote['fen']);
        $row = ['site_id'=>$this->site_id, 'member_id'=>$this->member_id, 'request_key'=>$key, 'sn'=>$sn, 'amount_fen'=>$quote['fen'],
            'expires_at'=>min(time()+900,$info['until']), 'payload'=>json_encode([
                'film_id'=>$args['film'],
                'show'=>$info,
                'params'=>$params,
                'orig_fen'=>$origFen,
                'saved_fen'=>$savedFen,
                'growth_points'=>$growthPoints,
            ], JSON_THROW_ON_ERROR)];
        return $this->saveQuote($row, $key);
    }

    protected function verifyQuote(array $row): void
    {
        $p = json_decode($row['payload'],true);
        $params = $p['params'];
        $quote = (new MovieGateway($this->site_id))->quote($params['cinemaId'],$p['film_id'],$params['showId'],explode('|',$params['seatId']));
        if ($quote['fen'] !== (int)$row['amount_fen'] || $quote['params'] !== array_intersect_key($params,$quote['params'])) throw new ApiException('座位或价格已更新，请重新选座');
    }

    protected function view(array $row): array
    {
        $p = json_decode($row['payload'],true);
        $state = $row['state'];
        if ($state === 'quoted' && $row['expires_at'] <= time()) $state = 'expired';
        if ($state === 'paying' && $row['expires_at'] <= time()) $state = 'payment_check';
        $amountFen = (int)$row['amount_fen'];
        $savedFen = NativeSavings::fen($p, $amountFen) ?? 0;
        $origFen = $amountFen + $savedFen;
        $growthPoints = (int)($p['growth_awarded'] ?? $p['growth_points'] ?? MovieFulfillment::calcGrowthPoints($amountFen));
        return ['id'=>$row['sn'],'title'=>$p['show']['film'],'cinema'=>$p['show']['cinema'],'time'=>$p['show']['time'],
            'seat'=>$p['params']['seat'],'state'=>$state,'status'=>MovieFulfillment::LABELS[$state],
            'amount'=>number_format($amountFen/100,2,'.',''),
            'orig_amount'=>$origFen > $amountFen ? number_format($origFen/100,2,'.','') : '',
            'saved_fen'=>$savedFen,
            'saved_amount'=>number_format($savedFen/100,2,'.',''),
            'growth_points'=>$growthPoints,
            'growth_awarded'=>!empty($p['growth_awarded_at']),
            'point_points'=>(int)($p['point_awarded'] ?? MovieFulfillment::calcOrderPoints($amountFen, MovieFulfillment::pointsPerYuan($this->site_id) ?? 0.0)),
            'point_awarded'=>!empty($p['point_awarded_at']),
            'expires_at'=>$row['expires_at'],
            'can_pay'=>in_array($state,['quoted','paying'],true) && $row['expires_at'] > time() && MovieGateway::approved($row['sn']),
            'tickets'=>$state === 'issued' ? json_decode($row['tickets'],true) : null];
    }

}
