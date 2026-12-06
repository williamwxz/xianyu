<?php
namespace addon\baijia_tools\app\service\api;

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
        $pf = KfcGateway::pfForBrand($brand);
        $source = KfcSupply::forNewOrder($this->site_id,(string)$args['source']);
        $catalog = KfcSupply::catalog($source);
        $menu = $brand === 'kfc'
            ? $catalog->kfc($args['city'],$args['store'])
            : $catalog->dining($brand,$args['city'],$args['store']);
        $items = array_column($menu['items'],'available','id');
        if (!is_array($args['goods'])) throw new ApiException('请选择餐品');
        $goods = KfcGateway::brandCart($brand,$args['goods']);
        $idKey = ['kfc'=>'linkId','mcdonalds'=>'code','starbucks'=>'productId','nayuki'=>'itemId','pizzahut'=>'linkId'][$brand];
        foreach ($goods as $item) {
            if (empty($items[$item[$idKey]])) throw new ApiException('餐品已停售，请刷新菜单');
        }
        $gateway = KfcSupply::gateway($this->site_id,['source'=>$source]);
        $quote = $pf === 'kfc'
            ? $gateway->quote($args['store'],$goods)
            : $gateway->quoteBrand($pf,$args['store'],$goods);
        $sn = 'KF'.bin2hex(random_bytes(12));
        $params = ['third_orderid'=>$sn,'pf'=>$pf,'uid'=>$this->uid(),'phone'=>$args['phone'],'storeId'=>$args['store'],
            'storeName'=>$quote['name'],'storeAddress'=>$quote['address'],'goods'=>KfcGateway::encode($goods)];
        if ($pf !== 'xbk') $params['packFlag'] = '1';
        return $this->saveQuote(['site_id'=>$this->site_id,'member_id'=>$this->member_id,'sn'=>$sn,'request_key'=>$key,
            'amount_fen'=>$quote['fen'],'expires_at'=>time()+600,'payload'=>json_encode(['source'=>$source,'params'=>$params,'summary'=>$quote['summary']],JSON_THROW_ON_ERROR)],$key);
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
            : $gateway->quoteBrand($pf,$params['storeId'],$goods);
        if ($quote['fen'] !== (int)$row['amount_fen']) throw new ApiException('餐品价格已更新，请重新选餐');
    }

    protected function view(array $row): array
    {
        $payload = json_decode($row['payload'],true);
        $state = $row['state'];
        if ($row['expires_at'] <= time() && $state === 'quoted') $state = 'expired';
        if ($row['expires_at'] <= time() && $state === 'paying') $state = 'payment_check';
        return ['id'=>$row['sn'],'title'=>$payload['params']['storeName'],'address'=>$payload['params']['storeAddress'],
            'summary'=>$payload['summary'],'state'=>$state,'status'=>KfcFulfillment::LABELS[$state],
            'amount'=>number_format($row['amount_fen']/100,2,'.',''),
            'pickup'=>$state === 'issued' ? (json_decode($row['tickets'],true)['ticketcode'][0] ?? '') : '',
            'can_pay'=>in_array($state,['quoted','paying'],true) && KfcSupply::active($this->site_id) === ($payload['source'] ?? KfcSupply::ORIGINAL) && KfcGateway::approved($row['sn'])];
    }
}
