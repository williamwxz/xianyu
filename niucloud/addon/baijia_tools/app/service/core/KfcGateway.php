<?php
namespace addon\baijia_tools\app\service\core;

use core\exception\ApiException;

class KfcGateway extends NativeTradeGateway
{
    protected const PREFIX = 'diancan';
    protected const APPROVAL = 'HAOJINGKE.KFC_APPROVED_ORDER';
    protected const CREATE_METHOD = 'orderpay';
    protected const UNSIGNED = ['kfcordercheck', 'kfcgoodsdetail'];

    public function quote(string $store, array $goods): array
    {
        $response = $this->call('kfcordercheck', ['storeCode'=>$store, 'goods'=>self::encode($goods)]);
        if ((string)($response['storeCode'] ?? '') !== $store || !in_array($response['officialStatus'] ?? null,[true,1,'1'],true))
            throw new ApiException('门店已暂停接单');
        $expected = [];
        foreach ($goods as $item) $expected[] = [$item['linkId'], $item['quantity']];
        $actual = [];
        $summary = [];
        foreach ($response['goods'] ?? [] as $item) {
            $actual[] = [(string)$item['goodsId'], (int)$item['num']];
            $summary[] = $item['goodsName'].' × '.$item['num'];
        }
        sort($expected);
        sort($actual);
        if (!$expected || $expected !== $actual || empty($response['name']) || empty($response['address']))
            throw new ApiException('门店餐品已更新，请重新选餐');
        $amount = (string)($response['totalAmount'] ?? '');
        if (!preg_match('/^[0-9]{1,6}(?:\.[0-9]{1,2})?$/D',$amount) || (float)$amount <= 0)
            throw new ApiException('暂时无法确认餐品金额');
        return ['fen'=>(int)round((float)$amount*100),'name'=>$response['name'],'address'=>$response['address'],'summary'=>implode('、',$summary)];
    }

    public static function encode(array $goods): string
    {
        return json_encode($goods, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function cart(array $cart): array
    {
        if (!$cart || count($cart)>20) throw new ApiException('请选择 1 至 20 种餐品');
        $goods = [];
        foreach ($cart as $line) {
            if (!is_array($line) || !self::validId($line['linkId'] ?? null) || !self::quantity($line['quantity'] ?? null))
                throw new ApiException('餐品或数量无效');
            $item = ['linkId'=>$line['linkId'],'quantity'=>$line['quantity']];
            if (!empty($line['childLinkId'])) {
                if (!self::validId($line['childLinkId'])) throw new ApiException('餐品规格无效');
                $item['childLinkId'] = $line['childLinkId'];
            }
            $options = $line['condimentItems'] ?? [];
            if (!is_array($options) || count($options)>40) throw new ApiException('配料数量无效');
            foreach ($options as $option) {
                if (!is_array($option) || !self::validId($option['condimentLinkId'] ?? null) || !self::validId($option['linkId'] ?? null) || !self::quantity($option['quantity'] ?? null))
                    throw new ApiException('配料选择无效');
                $item['condimentItems'][] = array_intersect_key($option,array_flip(['condimentLinkId','linkId','quantity']));
            }
            $goods[] = $item;
        }
        return $goods;
    }

    private static function validId($id): bool
    {
        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$id);
    }

    private static function quantity($quantity): bool
    {
        return is_int($quantity) && $quantity >= 1 && $quantity <= 99;
    }
}
