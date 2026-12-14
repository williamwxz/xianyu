<?php
namespace addon\baijia_tools\app\service\api;

use addon\baijia_tools\app\service\core\NativeSavings;
use addon\baijia_tools\app\service\core\DiningShare;
use addon\baijia_tools\app\service\core\DiningNotifyService;
use addon\baijia_tools\app\service\core\KfcGateway;
use addon\baijia_tools\app\service\core\KfcFulfillment;
use addon\baijia_tools\app\service\core\KfcSupply;
use core\exception\ApiException;

class KfcOrderService extends NativeOrderService
{
    protected const TABLE = 'baijia_kfc_order';
    protected const GATEWAY = KfcGateway::class;
    protected const TRADE = KfcFulfillment::TRADE;
    protected const DESCRIPTION = '的确省在线点餐到店自取';

    public function checkout(array $args): array
    {
        $key = $args['request_key'];
        if (!preg_match('/^[A-Za-z0-9_-]{16,48}$/D',$key) || !preg_match('/^1[0-9]{10}$/D',$args['phone'])) throw new ApiException('请确认手机号和餐品');
        $existing = $this->mine()->where('request_key',$key)->find();
        if ($existing) return $this->view($existing);
        if (!$args['city'] || !$args['store']) throw new ApiException('请选择门店');
        $brand = (string)($args['brand'] ?? 'kfc');
        // 就餐方式: packFlag 1 = 打包带走, 0 = 店内堂食. 星巴克 orders omit packFlag.
        $dineIn = ($args['dine'] ?? 'pack') === 'dine';
        $pf = KfcGateway::pfForBrand($brand);
        $source = KfcSupply::forNewOrder($this->site_id,(string)$args['source']);
        $catalog = KfcSupply::catalog($source);
        $menu = $brand === 'kfc'
            ? $catalog->kfc($args['city'],$args['store'])
            : $catalog->dining($brand,$args['city'],$args['store']);
        $menuById = [];
        foreach ($menu['items'] as $m) {
            if (isset($m['id'])) $menuById[(string)$m['id']] = $m;
        }
        if (!is_array($args['goods'])) throw new ApiException('请选择餐品');
        $goods = KfcGateway::brandCart($brand,$args['goods']);
        $idKey = ['kfc'=>'linkId','mcdonalds'=>'code','starbucks'=>'productId','nayuki'=>'itemId','pizzahut'=>'linkId'][$brand];
        $qtyKey = ['kfc'=>'quantity','mcdonalds'=>'quantity','starbucks'=>'num','nayuki'=>'count','pizzahut'=>'count'][$brand];
        $menuOrigFen = 0;      // display comparison total (strike-through prices)
        $menuOfficialFen = 0;  // what the store charges: official price, or the plain price for other lines
        $menuMemberFen = 0;    // what the menu shows the member
        $channelPriced = false;
        foreach ($goods as $item) {
            $itemId = (string)$item[$idKey];
            if (empty($menuById[$itemId]['available'])) throw new ApiException('餐品已停售，请刷新菜单');
            $m = $menuById[$itemId];
            $qty = max(1, (int)($item[$qtyKey] ?? 1));
            $unitOrig = max((int)($m['original_price_fen'] ?? 0), (int)($m['price_fen'] ?? 0));
            $menuOrigFen += $unitOrig * $qty;
            $unitMember = (int)($m['price_fen'] ?? 0);
            $menuMemberFen += $unitMember * $qty;
            $menuOfficialFen += ($unitMember + max(0, (int)($m['share_fen'] ?? 0))) * $qty;
            if (!empty($m['channel_priced'])) $channelPriced = true;
        }
        $gateway = KfcSupply::gateway($this->site_id,['source'=>$source]);
        $quote = $pf === 'kfc'
            ? $gateway->quote($args['store'],$goods)
            : $gateway->quoteBrand($pf,$args['store'],$goods,$dineIn);
        $supplierFen = (int)$quote['fen'];
        // When the cart has channel-priced lines (让利 brands) the member pays the menu total
        // (official − share per line, at any rate including 0%), plus whatever the supplier adds
        // above the store total (e.g. packaging). Without channel prices (星巴克) the member pays
        // the supplier total. supplier_fen is kept separately for the pre-submit recheck.
        $payFen = DiningShare::checkoutFen($menuMemberFen, $menuOfficialFen, $supplierFen, $channelPriced);
        $discountFen = max(0, $supplierFen - $payFen);
        $origFen = max($supplierFen, (int)($quote['orig_fen'] ?? 0), $menuOrigFen);
        $savedFen = max(0, $origFen - $payFen);
        $growthPoints = KfcFulfillment::calcGrowthPoints($payFen);
        $sn = 'KF'.bin2hex(random_bytes(12));
        $params = ['third_orderid'=>$sn,'pf'=>$pf,'uid'=>$this->uid(),'phone'=>$args['phone'],'storeId'=>$args['store'],
            'storeName'=>$quote['name'],'storeAddress'=>$quote['address'],'goods'=>KfcGateway::encode($goods)];
        if ($pf !== 'xbk') $params['packFlag'] = $dineIn ? '0' : '1';
        return $this->saveQuote(['site_id'=>$this->site_id,'member_id'=>$this->member_id,'sn'=>$sn,'request_key'=>$key,
            'amount_fen'=>$payFen,'expires_at'=>time()+600,'payload'=>json_encode([
                'source'=>$source,
                'supplier_fen'=>$supplierFen,
                'discount_fen'=>$discountFen,
                'params'=>$params,
                'summary'=>$quote['summary'],
                'orig_fen'=>$origFen,
                'saved_fen'=>$savedFen,
                'growth_points'=>$growthPoints,
            ],JSON_THROW_ON_ERROR)],$key);
    }

    protected function verifyQuote(array $row): void
    {
        $payload = json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
        KfcSupply::forNewOrder($this->site_id,$payload['source'] ?? KfcSupply::ORIGINAL);
        $params = $payload['params'];
        $pf = (string)($params['pf'] ?? 'kfc');
        $goods = json_decode($params['goods'],true,512,JSON_THROW_ON_ERROR);
        $gateway = KfcSupply::gateway($this->site_id,$payload);
        $quote = $pf === 'kfc'
            ? $gateway->quote($params['storeId'],$goods)
            : $gateway->quoteBrand($pf,$params['storeId'],$goods,($params['packFlag'] ?? '1') === '0');
        $expected = (int)($payload['supplier_fen'] ?? $row['amount_fen']);
        if ($quote['fen'] !== $expected) throw new ApiException('餐品价格已更新，请重新选餐');
    }

    public function notifyConfig(): array
    {
        return ['tmpl_ids' => (new DiningNotifyService())->publicTmplIds((int)$this->site_id)];
    }

    protected function view(array $row): array
    {
        $payload = json_decode($row['payload'],true);
        $state = $row['state'];
        if ($row['expires_at'] <= time() && $state === 'quoted') $state = 'expired';
        if ($row['expires_at'] <= time() && $state === 'paying') $state = 'payment_check';
        $tickets = $state === 'issued' ? (json_decode((string)$row['tickets'],true) ?: []) : [];
        $images = is_array($tickets['ticketimage'] ?? null) ? array_values($tickets['ticketimage']) : [];
        $pf = (string)($payload['params']['pf'] ?? 'kfc');
        $brandNames = ['kfc'=>'肯德基','mdl'=>'麦当劳','xbk'=>'星巴克','nx'=>'奈雪的茶','bsk'=>'必胜客'];
        $amountFen = (int)$row['amount_fen'];
        $savedFen = NativeSavings::fen($payload, $amountFen) ?? 0;
        $origFen = $amountFen + $savedFen;
        $growthPoints = (int)($payload['growth_awarded'] ?? $payload['growth_points'] ?? KfcFulfillment::calcGrowthPoints($amountFen));
        return [
            'id'=>$row['sn'],
            'brand'=>$pf,
            'brand_name'=>$brandNames[$pf] ?? '在线点餐',
            'title'=>$payload['params']['storeName'],
            'address'=>$payload['params']['storeAddress'],
            'phone'=>(string)($payload['params']['phone'] ?? ''),
            'summary'=>$payload['summary'],
            'dine'=>$pf === 'xbk' ? 'pickup' : ((($payload['params']['packFlag'] ?? '1') === '0') ? 'dine' : 'pack'),
            'state'=>$state,
            'status'=>KfcFulfillment::LABELS[$state],
            'amount'=>number_format($amountFen/100,2,'.',''),
            'orig_amount'=>$origFen > $amountFen ? number_format($origFen/100,2,'.','') : '',
            'saved_fen'=>$savedFen,
            'saved_amount'=>number_format($savedFen/100,2,'.',''),
            'growth_points'=>$growthPoints,
            'growth_awarded'=>!empty($payload['growth_awarded_at']),
            'point_points'=>(int)($payload['point_awarded'] ?? KfcFulfillment::calcOrderPoints($amountFen, KfcFulfillment::pointsPerYuan($this->site_id) ?? 0.0)),
            'point_awarded'=>!empty($payload['point_awarded_at']),
            'pickup'=>(string)($tickets['ticketcode'][0] ?? ''),
            'pickup_qr'=>(string)($images[0] ?? ''),
            'pickup_qrs'=>$images,
            'can_pay'=>in_array($state,['quoted','paying'],true) && KfcSupply::active($this->site_id) === ($payload['source'] ?? KfcSupply::ORIGINAL) && KfcGateway::approved($row['sn']),
        ];
    }
}
