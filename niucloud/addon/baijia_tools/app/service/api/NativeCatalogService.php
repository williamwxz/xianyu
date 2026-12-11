<?php
namespace addon\baijia_tools\app\service\api;

use addon\baijia_tools\app\service\core\DiningShare;
use addon\baijia_tools\app\service\core\KfcCity;
use addon\baijia_tools\app\service\core\MovieCatalog;
use core\base\BaseApiService;
use core\exception\ApiException;
use GuzzleHttp\Client;
use think\facade\Cache;

class NativeCatalogService extends BaseApiService
{
    /** Monotonic (hrtime) deadline in seconds for a multi-call request; null = per-call timeout only. */
    private ?float $deadline = null;

    /**
     * Applies 在线点餐让利 when the supplier gives a channel price below the official price.
     * Returns [member price, original price or null, share per unit]. share_fen is what checkout
     * subtracts from the supplier's official total; it is removed before the menu is returned.
     */
    private function shared(int $officialFen, ?int $channelFen, int $priceFen, ?int $origFen): array
    {
        // channel_priced: the line has a valid lower channel price, so checkout prices it from the
        // menu (official − share) even when the configured rate gives no discount.
        $eligible = $channelFen !== null && $channelFen > 0 && $channelFen < $officialFen;
        $member = DiningShare::memberFen($officialFen, $channelFen, DiningShare::rate((int)$this->site_id));
        // At 0% (or no usable channel price) the member pays the official price, never the bare channel price.
        if ($member >= $officialFen) return [$officialFen, $origFen !== null && $origFen > $officialFen ? $origFen : null, 0, $eligible];
        return [$member, $officialFen, $officialFen - $member, $eligible];
    }

    private function read(string $method, array $params): array
    {
        $key = (string)env('HAOJINGKE.APIKEY', '');
        if (!$key || (int)$this->site_id !== (int)env('HAOJINGKE.SITE_ID', 0)) {
            throw new ApiException('本站暂未开通该服务');
        }
        $timeout = 10.0;
        if ($this->deadline !== null) {
            $timeout = min($timeout, $this->deadline - hrtime(true) / 1e9);
            if ($timeout < 0.5) throw new ApiException('供应商响应超时，请稍后重试');
        }
        try {
            $response = (new Client(['timeout' => $timeout, 'connect_timeout' => min(4.0, $timeout), 'allow_redirects' => false]))
                ->post('https://api-gw.haojingke.com/index.php/v2/api/' . $method, ['query' => ['apikey' => $key] + $params]);
            $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\Throwable $e) {
            throw new ApiException('供应商暂时无法连接，请重试');
        }
        // Simple items without options may return 999999 "单品无详情"; ordercheck still validates item and price.
        if (in_array($method, ['diancan/kfcgoodsdetail', 'diancan/bskgoodsdetail', 'diancan/mdlgoodsdetail'], true)
            && (string)($body['status_code'] ?? '') === '999999'
            && trim((string)($body['message'] ?? '')) === '单品无详情') {
            return $method === 'diancan/kfcgoodsdetail'
                ? ['linkId'=>$params['linkId'],'menuFlag'=>'1','condimentRoundList'=>[]]
                : [];
        }
        if ((string)($body['status_code'] ?? '') !== '200') throw new ApiException('供应商暂未提供该数据，请稍后重试');
        if (($body['data'] ?? null) === '' || ($body['data'] ?? null) === null) return [];
        if (!is_array($body['data'])) throw new ApiException('供应商数据格式有误');
        return $body['data'];
    }

    private function cityId(string $name, bool $movie): ?int
    {
        $method = $movie ? 'movie/citylist' : 'diancan/getcity';
        $cities = Cache::remember('baijia_city_v1_' . $this->site_id . ($movie ? '_movie' : '_kfc'), function () use ($method) {
            $rows = $this->read($method, []);
            $cities = [];
            foreach ($rows['list'] ?? $rows as $row) {
                $city = $row['cityName'] ?? $row['regionName'] ?? '';
                if ($city !== '' && !empty($row['cityId'])) $cities[preg_replace('/市$/u', '', $city)] = (int)$row['cityId'];
            }
            if (!$cities) throw new ApiException('城市目录暂不可用');
            return $cities;
        }, 3600);
        return $cities[preg_replace('/市$/u', '', trim($name))] ?? null;
    }

    private static function coord($value, float $min, float $max): ?float
    {
        if (!is_numeric($value)) return null;
        $n = (float)$value;
        if (!is_finite($n) || $n == 0.0 || $n < $min || $n > $max) return null;
        return round($n, 6);
    }

    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $r = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);
        return (int)round(2 * $r * asin(min(1.0, sqrt($a))));
    }

    public static function formatDistance(int $meters): string
    {
        if ($meters < 1000) return max(1, $meters) . 'm';
        $km = $meters / 1000;
        return $km >= 100 ? number_format($km, 1, '.', '') . 'km' : number_format($km, 2, '.', '') . 'km';
    }

    public static function sortStoresByDistance(array $stores, ?float $lat, ?float $lng): array
    {
        $hasUser = $lat !== null && $lng !== null;
        $indexed = [];
        foreach (array_values($stores) as $idx => $s) {
            if ($hasUser && isset($s['lat'], $s['lng']) && is_numeric($s['lat']) && is_numeric($s['lng'])) {
                $m = self::distanceMeters($lat, $lng, (float)$s['lat'], (float)$s['lng']);
                $s['distance_m'] = $m;
                $s['distance'] = self::formatDistance($m);
            }
            $indexed[] = ['idx' => $idx, 'store' => $s];
        }
        usort($indexed, static function (array $a, array $b): int {
            $openCmp = ((int)!empty($b['store']['open'])) <=> ((int)!empty($a['store']['open']));
            if ($openCmp !== 0) return $openCmp;
            $da = isset($a['store']['distance_m']) ? (int)$a['store']['distance_m'] : PHP_INT_MAX;
            $db = isset($b['store']['distance_m']) ? (int)$b['store']['distance_m'] : PHP_INT_MAX;
            if ($da !== $db) return $da <=> $db;
            return $a['idx'] <=> $b['idx'];
        });
        return array_column($indexed, 'store');
    }

    private function store(array $row): array
    {
        return [
            'id' => (string)$row['storeCode'],
            'name' => (string)$row['name'],
            'address' => $row['address'] ?? '',
            'open' => in_array($row['officialStatus'] ?? false, [true, 1, '1'], true),
            'lat' => self::coord($row['lat'] ?? null, -90, 90),
            'lng' => self::coord($row['lng'] ?? null, -180, 180),
        ];
    }

    private function kfcStores(KfcCity $directory, string $city, int $id): array
    {
        $key = 'baijia_kfc_stores_v3_' . $this->site_id . '_' . $id . '_' . $city;
        return Cache::remember($key, function () use ($directory, $city, $id) {
            $rows = $this->read('diancan/kfcstorenear', ['cityId' => $id, 'keywords' => '']);
            $stores = [];
            foreach ($rows as $row) {
                if (empty($row['storeCode']) || empty($row['name']) || !$directory->matches($row, $city, $id)) continue;
                $stores[] = $this->store($row);
            }
            usort($stores, static fn($a, $b) => $b['open'] <=> $a['open']);
            return $stores;
        }, 60);
    }

    public function kfc(string $city, string $store, ?float $lat = null, ?float $lng = null): array
    {
        $directory = new KfcCity();
        $city = $directory->name($city);
        $id = $city === '' ? null : $this->cityId($city, false);
        $stores = $id ? $this->kfcStores($directory, $city, $id) : [];
        if ($store === '') return ['stores' => self::sortStoresByDistance($stores, $lat, $lng)];
        if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $store)) throw new ApiException('门店编号有误');
        if ($city !== '' && !in_array($store, array_column($stores, 'id'), true)) throw new ApiException('该门店不在当前城市，请重新选择门店');
        $row = $this->read('diancan/kfcgoods', ['storeCode' => $store]);
        if ((string)($row['storeCode'] ?? '') !== $store || empty($row['name'])) throw new ApiException('该门店菜单暂不可用');
        if ($id && !$directory->matches($row, $city, $id)) throw new ApiException('该门店地址与当前城市不符，请重新选择门店');
        $items = [];
        $groups = $row['menu'] ?? [];
        while ($groups) {
            $group = array_shift($groups);
            foreach ($group['childClassList'] ?? [] as $child) $groups[] = $child;
            foreach ($group['menuList'] ?? [] as $item) {
                $id = (string)($item['linkId'] ?? '');
                $price = $item['price'] ?? null;
                if (!$id || empty($item['nameCn']) || !is_numeric($price) || $price <= 0) continue;
                $orig = $item['orgPrice'] ?? null;
                $priceFen = (int)round($price * 100);
                $origFen = is_numeric($orig) && (float)$orig > (float)$price ? (int)round((float)$orig * 100) : null;
                [$priceFen, $origFen, $shareFen, $channelPriced] = $this->shared($priceFen, DiningShare::fen($item['amount'] ?? null), $priceFen, $origFen);
                $img = (string)($item['imageUrl'] ?? $item['imageCnUrl'] ?? '');
                $items[$id] = ['id' => $id, 'name' => $item['nameCn'], 'spec' => $group['topName'] ?? $group['nameCn'] ?? '',
                    'price_fen' => $priceFen, 'original_price_fen' => $origFen, 'share_fen' => $shareFen, 'channel_priced' => $channelPriced, 'stock' => null,
                    'image' => str_starts_with($img, 'http') ? $img : '',
                    'available' => empty($item['disabledStatus']) && empty($item['invalidFlag'])];
            }
        }
        return ['store' => $this->store($row), 'items' => array_values($items)];
    }

    public function kfcItem(string $store, string $item): array
    {
        foreach ([$store,$item] as $id) {
            if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$id)) throw new ApiException('门店或餐品编号有误');
        }
        return $this->read('diancan/kfcgoodsdetail',['storeCode'=>$store,'linkId'=>$item]);
    }

    private function diningStoreRow(string $brand, array $row): ?array
    {
        if ($brand === 'mcdonalds') {
            $id = (string)($row['storeCode'] ?? '');
            $name = (string)($row['name'] ?? '');
            $address = (string)($row['address'] ?? '');
            $open = in_array($row['officialStatus'] ?? false, [true, 1, '1'], true);
        } elseif ($brand === 'starbucks') {
            $id = (string)($row['storeId'] ?? '');
            $name = (string)($row['name'] ?? '');
            $address = (string)($row['address'] ?? '');
            $open = in_array($row['openStatus'] ?? false, [true, 1, '1'], true);
        } elseif ($brand === 'nayuki') {
            $id = (string)($row['storeId'] ?? '');
            $name = (string)($row['storeName'] ?? '');
            $address = (string)($row['storeAddress'] ?? '');
            $open = in_array($row['officialStatus'] ?? false, [true, 1, '1'], true);
        } else {
            $id = (string)($row['storeCode'] ?? '');
            $name = (string)($row['storeName'] ?? '');
            $address = (string)($row['storeAddress'] ?? '');
            $open = in_array($row['openStatus'] ?? $row['officialStatus'] ?? false, [true, 1, '1'], true);
        }
        if ($id === '' || $name === '') return null;
        return [
            'id' => $id,
            'name' => $name,
            'address' => $address,
            'open' => $open,
            'lat' => self::coord($row['lat'] ?? null, -90, 90),
            'lng' => self::coord($row['lng'] ?? null, -180, 180),
        ];
    }

    private function diningStores(string $brand, KfcCity $directory, string $city, int $id): array
    {
        $key = 'baijia_dining_stores_v2_' . $this->site_id . '_' . $brand . '_' . $id . '_' . $city;
        return Cache::remember($key, function () use ($brand, $directory, $city, $id) {
            $calls = [
                'mcdonalds' => ['diancan/mdlstorenear', ['cityId' => $id, 'keywords' => '']],
                'starbucks' => ['diancan/xbkstore', ['cityId' => $id, 'keywords' => '']],
                'nayuki' => ['diancan/nxstore', ['cityId' => $id, 'keywords' => '', 'receiverLat' => '', 'receiverLng' => '']],
                'pizzahut' => ['diancan/bskstore', ['cityId' => $id, 'keywords' => '', 'receiverLat' => '', 'receiverLng' => '']],
            ];
            [$method, $params] = $calls[$brand];
            $rows = $this->read($method, $params);
            $stores = [];
            foreach ($rows as $row) {
                if (!is_array($row)) continue;
                $check = [
                    'cityId' => $row['cityId'] ?? null,
                    'city' => $row['city'] ?? $row['cityName'] ?? '',
                    'address' => $row['address'] ?? $row['storeAddress'] ?? '',
                ];
                if (!$directory->matches($check, $city, $id)) continue;
                $store = $this->diningStoreRow($brand, $row);
                if ($store) $stores[] = $store;
            }
            usort($stores, static fn($a, $b) => $b['open'] <=> $a['open']);
            return $stores;
        }, 60);
    }

    public function dining(string $brand, string $city, string $store, ?float $lat = null, ?float $lng = null): array
    {
        if ($brand === 'kfc') return $this->kfc($city, $store, $lat, $lng);
        if (!in_array($brand, ['mcdonalds', 'starbucks', 'nayuki', 'pizzahut'], true)) {
            throw new ApiException('暂不支持该品牌在线点餐');
        }
        $directory = new KfcCity();
        $city = $directory->name($city);
        $id = $city === '' ? null : $this->cityId($city, false);
        $stores = $id ? $this->diningStores($brand, $directory, $city, $id) : [];
        if ($store === '') return ['stores' => self::sortStoresByDistance($stores, $lat, $lng)];
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $store)) throw new ApiException('门店编号有误');
        if ($city !== '' && !in_array($store, array_column($stores, 'id'), true)) {
            throw new ApiException('该门店不在当前城市，请重新选择门店');
        }

        $items = [];
        if ($brand === 'mcdonalds') {
            $row = $this->read('diancan/mdlgoods', ['storeCode' => $store, 'receiverLat' => '', 'receiverLng' => '']);
            $info = $this->diningStoreRow($brand, $row);
            if (!$info || $info['id'] !== $store) throw new ApiException('该门店菜单暂不可用');
            $groups = $row['menu'] ?? [];
            while ($groups) {
                $group = array_shift($groups);
                if (!is_array($group)) continue;
                foreach ($group['categories'] ?? [] as $child) $groups[] = $child;
                foreach ($group['productList'] ?? [] as $item) {
                    if (!is_array($item)) continue;
                    $pid = (string)($item['productCode'] ?? '');
                    $pi = is_array($item['priceInfo'] ?? null) ? $item['priceInfo'] : [];
                    $price = $pi['amount'] ?? $pi['eatInPrice'] ?? $pi['separatePrice'] ?? null;
                    if ($pid === '' || empty($item['productName']) || !is_numeric($price) || (float)$price <= 0) continue;
                    $orig = $pi['eatInPrice'] ?? $pi['separatePrice'] ?? null;
                    $priceFen = (int)round((float)$price * 100);
                    $origFen = is_numeric($orig) && (float)$orig > (float)$price ? (int)round((float)$orig * 100) : null;
                    $shareFen = 0;
                    $channelPriced = false;
                    if ($origFen !== null && DiningShare::fen($pi['amount'] ?? null) !== null) {
                        [$priceFen, $origFen, $shareFen, $channelPriced] = $this->shared($origFen, DiningShare::fen($pi['amount']), $priceFen, $origFen);
                    }
                    $sale = $item['saleStatus'] ?? 1;
                    $items[$pid] = [
                        'id' => $pid,
                        'name' => (string)$item['productName'],
                        'spec' => (string)($group['categoryName'] ?? ''),
                        'price_fen' => $priceFen,
                        'original_price_fen' => $origFen,
                        'share_fen' => $shareFen ?? 0,
                        'channel_priced' => $channelPriced,
                        'stock' => null,
                        'available' => !in_array($sale, [0, '0', false], true),
                        'has_options' => !empty($item['isChoices']) || !empty($item['supportChoice']) || !empty($item['mulSpec']) || !empty($item['groupList']),
                        'image' => str_starts_with((string)($item['productImage'] ?? ''), 'http') ? (string)$item['productImage'] : '',
                    ];
                }
            }
        } elseif ($brand === 'starbucks') {
            $row = $this->read('diancan/xbkgoods', ['storeId' => $store]);
            $info = $this->diningStoreRow($brand, $row);
            if (!$info || $info['id'] !== $store) throw new ApiException('该门店菜单暂不可用');
            $groups = $row['categories'] ?? [];
            while ($groups) {
                $group = array_shift($groups);
                if (!is_array($group)) continue;
                foreach ($group['sub_categories'] ?? [] as $child) $groups[] = $child;
                foreach ($group['products'] ?? [] as $item) {
                    if (!is_array($item)) continue;
                    $pid = (string)($item['id'] ?? '');
                    $price = $item['salePrice'] ?? $item['price'] ?? null;
                    if ($pid === '' || empty($item['name']) || !is_numeric($price) || (float)$price <= 0) continue;
                    $orig = $item['price'] ?? null;
                    $priceFen = (int)round((float)$price * 100);
                    $origFen = is_numeric($orig) && (float)$orig > (float)$price ? (int)round((float)$orig * 100) : null;
                    $ps = is_array($item['product_status'] ?? null) ? $item['product_status'] : [];
                    $sku = (string)($item['default_sku_id'] ?? $item['sku'] ?? '');
                    $items[$pid] = [
                        'id' => $pid,
                        'name' => (string)$item['name'],
                        'spec' => (string)($group['name'] ?? ''),
                        'price_fen' => $priceFen,
                        'original_price_fen' => $origFen,
                        'share_fen' => $shareFen ?? 0,
                        'stock' => null,
                        'available' => empty($ps['out_of_shelf']) && empty($ps['unavailable']),
                        'sku_id' => $sku,
                        'has_options' => !empty($item['has_customization']) || !empty($item['is_combo']) || $sku === '',
                        'image' => str_starts_with((string)($item['default_image'] ?? ''), 'http') ? (string)$item['default_image'] : '',
                    ];
                }
            }
        } elseif ($brand === 'nayuki') {
            $row = $this->read('diancan/nxgoods', ['storeId' => $store, 'receiverLat' => '', 'receiverLng' => '', 'delivery' => '0']);
            $info = $this->diningStoreRow($brand, $row);
            if (!$info || $info['id'] !== $store) throw new ApiException('该门店菜单暂不可用');
            foreach ($row['menu'] ?? [] as $group) {
                if (!is_array($group)) continue;
                foreach ($group['itemList'] ?? [] as $item) {
                    if (!is_array($item)) continue;
                    $pid = (string)($item['itemId'] ?? '');
                    $price = $item['discountPrice'] ?? $item['amount'] ?? null;
                    if ($pid === '' || empty($item['itemName']) || !is_numeric($price) || (float)$price <= 0) continue;
                    $orig = $item['amount'] ?? null;
                    $priceFen = (int)round((float)$price * 100);
                    $origFen = is_numeric($orig) && (float)$orig > (float)$price ? (int)round((float)$orig * 100) : null;
                    // discountPrice is the store price; amount is the lower channel price.
                    [$priceFen, $origFen, $shareFen, $channelPriced] = $this->shared($priceFen, DiningShare::fen($item['amount'] ?? null), $priceFen, $origFen);
                    $sku = (string)($item['skuCode'] ?? '');
                    $img = (string)($item['itemImage'] ?? $item['itemCoverImg'] ?? '');
                    $items[$pid] = [
                        'id' => $pid,
                        'name' => (string)$item['itemName'],
                        'spec' => (string)($group['name'] ?? ''),
                        'price_fen' => $priceFen,
                        'original_price_fen' => $origFen,
                        'share_fen' => $shareFen ?? 0,
                        'channel_priced' => $channelPriced,
                        'stock' => null,
                        'available' => !in_array($item['itemStatus'] ?? 1, [0, '0', false], true),
                        'sku_code' => $sku,
                        'has_options' => !empty($item['multiSpecification']) || !empty($item['newMultiSpecification']) || $sku === '',
                        'image' => str_starts_with($img, 'http') ? $img : '',
                    ];
                }
            }
        } else {
            $row = $this->read('diancan/bskgoods', ['storeCode' => $store, 'orderCode' => '', 'orderType' => 1, 'receiverLat' => '', 'receiverLng' => '']);
            $info = $this->diningStoreRow($brand, $row);
            if (!$info || $info['id'] !== $store) throw new ApiException('该门店菜单暂不可用');
            $groups = $row['menu'] ?? [];
            while ($groups) {
                $group = array_shift($groups);
                if (!is_array($group)) continue;
                foreach ($group['childClassList'] ?? [] as $child) $groups[] = $child;
                foreach ($group['menuList'] ?? [] as $item) {
                    if (!is_array($item)) continue;
                    $pid = (string)($item['linkId'] ?? '');
                    $price = $item['price'] ?? $item['amount'] ?? null;
                    $name = (string)($item['nameCn'] ?? $item['showNameCn'] ?? '');
                    if ($pid === '' || $name === '' || !is_numeric($price) || (float)$price <= 0) continue;
                    $orig = $item['orgPrice'] ?? null;
                    $priceFen = (int)round((float)$price * 100);
                    $origFen = is_numeric($orig) && (float)$orig > (float)$price ? (int)round((float)$orig * 100) : null;
                    [$priceFen, $origFen, $shareFen, $channelPriced] = $this->shared($priceFen, DiningShare::fen($item['amount'] ?? null), $priceFen, $origFen);
                    $items[$pid] = [
                        'id' => $pid,
                        'name' => $name,
                        'spec' => (string)($group['topName'] ?? $group['nameCn'] ?? ''),
                        'price_fen' => $priceFen,
                        'original_price_fen' => $origFen,
                        'share_fen' => $shareFen ?? 0,
                        'channel_priced' => $channelPriced,
                        'stock' => null,
                        'available' => empty($item['disabledStatus']),
                        'has_options' => empty($item['singleFlag']) || (string)($item['menuFlag'] ?? '') === '2',
                        'image' => str_starts_with((string)($item['imageUrl'] ?? ''), 'http') ? (string)$item['imageUrl'] : '',
                    ];
                }
            }
        }
        return ['brand' => $brand, 'store' => $info, 'items' => array_values($items)];
    }

    public function diningItem(string $brand, string $store, string $item): array
    {
        if ($brand === 'kfc') return $this->kfcItem($store, $item);
        foreach ([$store, $item] as $id) {
            if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $id)) throw new ApiException('门店或餐品编号有误');
        }
        $calls = [
            'mcdonalds' => ['diancan/mdlgoodsdetail', ['storeCode' => $store, 'productId' => $item]],
            'starbucks' => ['diancan/xbkgoodsdetail', ['storeId' => $store, 'productId' => $item]],
            'nayuki' => ['diancan/nxgoodsdetail', ['storeId' => $store, 'itemId' => $item]],
            'pizzahut' => ['diancan/bskgoodsdetail', ['storeCode' => $store, 'parLinkId' => $item, 'orderType' => 1]],
        ];
        if (!isset($calls[$brand])) throw new ApiException('暂不支持该品牌在线点餐');
        [$method, $params] = $calls[$brand];
        return $this->read($method, $params);
    }

    public function movies(string $city, string $film, string $cinema, int $page, ?float $lat = null, ?float $lng = null, string $tab = 'hot'): array
    {
        $id = $this->cityId($city, true);
        if (!$id) return ['list' => [], 'has_more' => false];
        if ($cinema !== '' && $film !== '') {
            $data = $this->read('movie/schedulelist', ['cinemaId' => $cinema]);
            $shows = [];
            foreach ($data['list'][$film] ?? [] as $day) {
                foreach ($day as $show) {
                    if (empty($show['showId'])) continue;
                    $shows[] = ['id' => $show['showId'], 'name' => $show['hallName'] ?? '', 'time' => $show['showTime'] ?? '',
                        'version' => $show['showVersionType'] ?? $show['planType'] ?? ''];
                }
            }
            return ['list' => $shows, 'has_more' => false];
        }
        if ($cinema !== '') return ['list' => $this->cinemaFilms($id, $cinema), 'has_more' => false];
        if ($film !== '') return $this->filmCinemas($id, $film, $page, $lat, $lng);
        $tab = MovieCatalog::tab($tab);
        if ($tab === 'cinema') return ['list' => $this->nearbyCinemas($id, $lat, $lng), 'has_more' => false];
        return ['list' => MovieCatalog::filterFilms($this->hotFilms($id), $tab), 'has_more' => false];
    }

    private function filmCinemas(int $id, string $film, int $page, ?float $lat, ?float $lng): array
    {
        $params = ['cityId' => $id, 'filmId' => $film, 'page' => max(1,min(1000,$page)), 'limit' => 20];
        $located = $lat !== null && $lng !== null;
        if ($located) $params += ['latitude' => $lat, 'longitude' => $lng];
        $data = $this->read('movie/showlist', $params);
        $rows = [];
        foreach ($data['list'] ?? [] as $item) if (!empty($item['cinemaId'])) $rows[] = ['id' => (string)$item['cinemaId'],
            'name' => $item['cinemaName'], 'address' => $item['address'] ?? '',
            'distance' => $located ? ($item['distance'] ?? '') : ''];
        return ['list' => $rows, 'has_more' => !empty($data['hasMore'])];
    }

    /** movie/hotlist mapped to film rows (incl. release_date / upcoming), cached 5 minutes per city. */
    private function hotFilms(int $id): array
    {
        return Cache::remember('baijia_movie_hot_v1_' . $this->site_id . '_' . $id, function () use ($id) {
            $data = $this->read('movie/hotlist', ['cityId' => $id]);
            $today = MovieCatalog::today();
            $rows = [];
            foreach ($data['list'] ?? [] as $item) {
                $row = is_array($item) ? MovieCatalog::filmRow($item, $today) : null;
                if ($row && $row['name'] !== '') $rows[] = $row;
            }
            return $rows;
        }, 300);
    }

    /**
     * 附近影院: no cinema-list endpoint is referenced for this supplier, so aggregate movie/showlist
     * (sorted by distance when located) across the first few now-showing films.
     */
    private function nearbyCinemas(int $id, ?float $lat, ?float $lng): array
    {
        $located = $lat !== null && $lng !== null;
        $key = 'baijia_movie_near_v1_' . $this->site_id . '_' . $id . ($located ? '_' . round($lat, 3) . '_' . round($lng, 3) : '');
        return Cache::remember($key, function () use ($id, $lat, $lng) {
            // The supplier has no cinema-list endpoint, so the tab samples page 1 of the top films.
            // One 8s budget covers hotlist and every showlist call: each call gets only the time left.
            $this->deadline = hrtime(true) / 1e9 + 8;
            try {
                $films = array_slice(MovieCatalog::filterFilms($this->hotFilms($id), 'hot'), 0, 5);
                $lists = [];
                $failure = null;
                foreach ($films as $film) {
                    if (hrtime(true) / 1e9 >= $this->deadline - 0.5) break;
                    try {
                        $lists[] = $this->filmCinemas($id, $film['id'], 1, $lat, $lng)['list'];
                    } catch (ApiException $e) {
                        $failure = $e;
                    }
                }
            } finally {
                $this->deadline = null;
            }
            if (!$lists && $failure) throw $failure;
            // Films exist but the budget ran out before any cinema lookup: don't cache an empty tab.
            if (!$lists && $films) throw new ApiException('供应商响应超时，请稍后重试');
            return MovieCatalog::mergeCinemas($lists);
        }, 300);
    }

    /** Films with shows in one cinema: movie/schedulelist is keyed by filmId; names/posters come from the hot list. */
    private function cinemaFilms(int $id, string $cinema): array
    {
        $data = $this->read('movie/schedulelist', ['cinemaId' => $cinema]);
        $known = [];
        foreach ($this->hotFilms($id) as $row) $known[$row['id']] = $row;
        $rows = [];
        foreach ($data['list'] ?? [] as $filmId => $days) {
            if (!is_array($days)) continue;
            $first = null;
            foreach ($days as $day) {
                foreach (is_array($day) ? $day : [] as $show) {
                    if (is_array($show) && !empty($show['showId'])) { $first = $show; break 2; }
                }
            }
            if (!$first) continue;
            $filmId = (string)$filmId;
            $row = $known[$filmId] ?? null;
            if (!$row) {
                $name = (string)($first['filmName'] ?? $first['name'] ?? '');
                if ($name === '') continue;
                $row = ['id' => $filmId, 'name' => $name, 'genre' => '', 'duration' => $first['duration'] ?? '', 'poster' => '',
                    'release_date' => '', 'upcoming' => false];
            }
            $rows[] = $row;
        }
        return $rows;
    }
}
