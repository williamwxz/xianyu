<?php
namespace addon\baijia_tools\app\service\core;

use core\exception\ApiException;

class KfcGateway extends NativeTradeGateway
{
    protected const PREFIX = 'diancan';
    protected const APPROVAL = 'HAOJINGKE.KFC_APPROVED_ORDER';
    protected const CREATE_METHOD = 'orderpay';
    protected const UNSIGNED = [
        'kfcordercheck', 'kfcgoodsdetail',
        'mdlordercheck', 'mdlgoodsdetail',
        'xbkordercheck', 'xbkgoodsdetail',
        'nxordercheck', 'nxgoodsdetail',
        'bskordercheck', 'bskgoodsdetail',
    ];
    public const BRAND_PF = [
        'kfc' => 'kfc',
        'mcdonalds' => 'mdl',
        'starbucks' => 'xbk',
        'nayuki' => 'nx',
        'pizzahut' => 'bsk',
    ];

    public static function pfForBrand(string $brand): string
    {
        if (!isset(self::BRAND_PF[$brand])) throw new ApiException('暂不支持该品牌在线点餐');
        return self::BRAND_PF[$brand];
    }

    public function quoteBrand(string $pfOrBrand, string $store, array $goods, bool $dineIn = false): array
    {
        $pf = self::BRAND_PF[$pfOrBrand] ?? $pfOrBrand;
        if ($pf === 'kfc') return $this->quote($store, $goods);
        $expected = [];
        $actual = [];
        $summary = [];
        if ($pf === 'mdl') {
            $response = $this->call('mdlordercheck', ['storeCode' => $store, 'goods' => self::encode($goods)]);
            if ((string)($response['storeCode'] ?? '') !== $store || !in_array($response['officialStatus'] ?? null, [true, 1, '1'], true))
                throw new ApiException('门店已暂停接单');
            foreach ($goods as $item) $expected[] = [(string)$item['code'], (int)$item['quantity']];
            foreach ($response['goods'] ?? [] as $item) {
                $actual[] = [(string)($item['goodsId'] ?? ''), (int)($item['num'] ?? 0)];
                $summary[] = ($item['goodsName'] ?? '') . ' × ' . (int)($item['num'] ?? 0);
            }
            $name = (string)($response['name'] ?? '');
            $address = (string)($response['address'] ?? '');
        } elseif ($pf === 'xbk') {
            $response = $this->call('xbkordercheck', ['storeId' => $store, 'goods' => self::encode($goods)]);
            if ((string)($response['storeId'] ?? '') !== $store || !in_array($response['openStatus'] ?? null, [true, 1, '1'], true))
                throw new ApiException('门店已暂停接单');
            foreach ($goods as $item) $expected[] = [(string)$item['productId'], (int)$item['num']];
            foreach ($response['goods'] ?? [] as $item) {
                $actual[] = [(string)($item['productId'] ?? ''), (int)($item['num'] ?? 0)];
                $summary[] = ($item['name'] ?? '') . ' × ' . (int)($item['num'] ?? 0);
            }
            $name = (string)($response['name'] ?? '');
            $address = (string)($response['address'] ?? '');
        } elseif ($pf === 'nx') {
            $response = $this->call('nxordercheck', ['storeId' => $store, 'goods' => self::encode($goods), 'packFlag' => $dineIn ? '0' : '1']);
            if ((string)($response['storeId'] ?? '') !== $store || !in_array($response['officialStatus'] ?? null, [true, 1, '1'], true))
                throw new ApiException('门店已暂停接单');
            foreach ($goods as $item) $expected[] = [(string)$item['itemId'], (int)$item['count']];
            foreach ($response['goods'] ?? [] as $item) {
                $actual[] = [(string)($item['itemId'] ?? ''), (int)($item['itemCount'] ?? 0)];
                $summary[] = ($item['itemName'] ?? '') . ' × ' . (int)($item['itemCount'] ?? 0);
            }
            $name = (string)($response['storeName'] ?? '');
            $address = (string)($response['storeAddress'] ?? '');
        } elseif ($pf === 'bsk') {
            $response = $this->call('bskordercheck', ['storeCode' => $store, 'orderCode' => '', 'orderType' => 1, 'goods' => self::encode($goods)]);
            if ((string)($response['storeCode'] ?? '') !== $store || !in_array($response['officialStatus'] ?? null, [true, 1, '1'], true))
                throw new ApiException('门店已暂停接单');
            foreach ($goods as $item) $expected[] = [(string)$item['linkId'], (int)$item['count']];
            foreach ($response['goods'] ?? [] as $item) {
                $actual[] = [(string)($item['goodsId'] ?? ''), (int)($item['num'] ?? 0)];
                $summary[] = ($item['goodsName'] ?? '') . ' × ' . (int)($item['num'] ?? 0);
            }
            $name = (string)($response['storeName'] ?? '');
            $address = (string)($response['storeAddress'] ?? '');
        } else {
            throw new ApiException('暂不支持该品牌在线点餐');
        }
        sort($expected);
        sort($actual);
        if (!$expected || $expected !== $actual || $name === '' || $address === '')
            throw new ApiException('门店餐品已更新，请重新选餐');
        $amount = (string)($response['totalAmount'] ?? '');
        if (!preg_match('/^[0-9]{1,6}(?:\.[0-9]{1,2})?$/D', $amount) || (float)$amount <= 0)
            throw new ApiException('暂时无法确认餐品金额');
        $fen = (int)round((float)$amount * 100);
        $origFen = self::extractOriginalFen($response, $fen);
        return ['fen' => $fen, 'orig_fen' => $origFen, 'name' => $name, 'address' => $address, 'summary' => implode('、', $summary)];
    }

    private static function extractOriginalFen(array $response, int $paidFen): int
    {
        foreach (['totalOriginalAmount', 'originalTotalAmount', 'totalOrgPrice', 'orgTotalAmount', 'originalAmount', 'marketTotalAmount'] as $k) {
            if (is_numeric($response[$k] ?? null) && (float)$response[$k] > 0) {
                $cand = (int)round((float)$response[$k] * 100);
                if ($cand >= $paidFen) return $cand;
            }
        }
        $sum = 0;
        $hasOrig = false;
        foreach ($response['goods'] ?? [] as $g) {
            if (!is_array($g)) continue;
            $qty = max(1, (int)($g['num'] ?? $g['itemCount'] ?? $g['quantity'] ?? 1));
            $unit = null;
            foreach (['orgPrice', 'originalPrice', 'marketPrice', 'originPrice', 'price'] as $pk) {
                if (is_numeric($g[$pk] ?? null) && (float)$g[$pk] > 0) {
                    $unit = (float)$g[$pk];
                    if ($pk !== 'price') $hasOrig = true;
                    break;
                }
            }
            if ($unit !== null) $sum += (int)round($unit * 100) * $qty;
        }
        return ($hasOrig && $sum >= $paidFen) ? $sum : $paidFen;
    }

    public static function brandCart(string $brand, array $cart): array
    {
        if ($brand === 'kfc') return self::cart($cart);
        if (!$cart || count($cart) > 20) throw new ApiException('请选择 1 至 20 种餐品');
        $goods = [];
        if ($brand === 'mcdonalds') {
            foreach ($cart as $line) {
                if (!is_array($line) || !self::validId($line['code'] ?? null) || !self::quantity($line['quantity'] ?? null))
                    throw new ApiException('餐品或数量无效');
                $item = ['code' => $line['code'], 'quantity' => $line['quantity']];
                if (!empty($line['comboItems'])) {
                    if (!is_array($line['comboItems']) || count($line['comboItems']) > 40) throw new ApiException('套餐配餐无效');
                    $combos = [];
                    foreach ($line['comboItems'] as $combo) {
                        if (!is_array($combo) || !self::validId($combo['code'] ?? null)) throw new ApiException('套餐子项无效');
                        $choicesCode = (string)($combo['choicesCode'] ?? '');
                        if (!preg_match('/^[A-Za-z0-9_-]{0,64}$/D', $choicesCode)) throw new ApiException('套餐分组无效');
                        $c = ['choicesCode' => $choicesCode, 'code' => $combo['code']];
                        if (isset($combo['quantity'])) {
                            if (!self::quantity($combo['quantity'])) throw new ApiException('套餐子项数量无效');
                            $c['quantity'] = $combo['quantity'];
                        }
                        $combos[] = $c;
                    }
                    $item['comboItems'] = $combos;
                }
                $goods[] = $item;
            }
            return $goods;
        }
        if ($brand === 'starbucks') {
            foreach ($cart as $line) {
                if (!is_array($line) || !self::validId($line['productId'] ?? null) || !self::validId($line['skuId'] ?? null) || !self::quantity($line['num'] ?? null))
                    throw new ApiException('餐品、杯型或数量无效');
                $item = ['productId' => $line['productId'], 'skuId' => $line['skuId'], 'num' => $line['num']];
                if (!empty($line['addExtra'])) {
                    if (!is_array($line['addExtra']) || count($line['addExtra']) > 30) throw new ApiException('定制配料数量无效');
                    $extras = [];
                    foreach ($line['addExtra'] as $ex) {
                        $qty = (string)($ex['qty'] ?? '');
                        if (!is_array($ex) || !self::validId($ex['extra_sku'] ?? null) || !preg_match('/^[1-9][0-9]?$/D', $qty))
                            throw new ApiException('定制配料无效');
                        $extras[] = ['extra_sku' => $ex['extra_sku'], 'qty' => $qty];
                    }
                    $item['addExtra'] = $extras;
                }
                $goods[] = $item;
            }
            return $goods;
        }
        if ($brand === 'nayuki') {
            foreach ($cart as $line) {
                if (!is_array($line) || !self::validId($line['itemId'] ?? null) || !self::validId($line['skuCode'] ?? null) || !self::quantity($line['count'] ?? null))
                    throw new ApiException('饮品、规格或数量无效');
                $item = ['itemId' => $line['itemId'], 'count' => $line['count'], 'skuCode' => $line['skuCode']];
                if (!empty($line['accessories'])) {
                    if (!is_array($line['accessories']) || count($line['accessories']) > 20) throw new ApiException('加料数量无效');
                    foreach ($line['accessories'] as $acc) {
                        if (!self::validId($acc)) throw new ApiException('加料选项无效');
                    }
                    $item['accessories'] = array_values($line['accessories']);
                }
                foreach (['spuAttrsType2', 'spuAttrsType4'] as $attr) {
                    if (!empty($line[$attr])) {
                        if (!self::validId($line[$attr])) throw new ApiException('饮品属性无效');
                        $item[$attr] = $line[$attr];
                    }
                }
                $goods[] = $item;
            }
            return $goods;
        }
        if ($brand === 'pizzahut') {
            foreach ($cart as $line) {
                if (!is_array($line) || !self::validId($line['linkId'] ?? null) || !self::quantity($line['count'] ?? null))
                    throw new ApiException('餐品或数量无效');
                $item = ['linkId' => $line['linkId'], 'count' => $line['count']];
                if (!empty($line['mealRoundList'])) {
                    if (!is_array($line['mealRoundList']) || count($line['mealRoundList']) > 20) throw new ApiException('套餐分组无效');
                    $rounds = [];
                    foreach ($line['mealRoundList'] as $round) {
                        $roundId = $round['mealRoundId'] ?? null;
                        if (!is_array($round) || !is_string($roundId) || !preg_match('/^[A-Za-z0-9_-]{0,64}$/D', $roundId))
                            throw new ApiException('套餐分组无效');
                        $r = ['mealRoundId' => $roundId];
                        if (!empty($round['mealItemList'])) {
                            if (!is_array($round['mealItemList']) || count($round['mealItemList']) > 20) throw new ApiException('套餐子项无效');
                            $subs = [];
                            foreach ($round['mealItemList'] as $sub) {
                                if (!is_array($sub) || !self::validId($sub['linkId'] ?? null) || !self::quantity($sub['quantity'] ?? null))
                                    throw new ApiException('套餐子项无效');
                                $subs[] = ['linkId' => $sub['linkId'], 'quantity' => $sub['quantity']];
                            }
                            $r['mealItemList'] = $subs;
                        }
                        $rounds[] = $r;
                    }
                    $item['mealRoundList'] = $rounds;
                }
                $goods[] = $item;
            }
            return $goods;
        }
        throw new ApiException('暂不支持该品牌在线点餐');
    }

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
        $fen = (int)round((float)$amount * 100);
        return ['fen'=>$fen,'orig_fen'=>self::extractOriginalFen($response, $fen),'name'=>$response['name'],'address'=>$response['address'],'summary'=>implode('、',$summary)];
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
