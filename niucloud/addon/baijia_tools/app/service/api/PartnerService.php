<?php
namespace addon\baijia_tools\app\service\api;

use addon\baijia_tools\app\service\core\CpsOrderNormalizer as N;
use addon\baijia_tools\app\service\core\CpsOrderService;
use addon\baijia_tools\app\service\core\PartnerShop;
use addon\baijia_tools\app\service\core\ReferralCommission;
use app\service\core\weapp\CoreWeappService;
use core\base\BaseApiService;
use core\exception\ApiException;
use think\facade\Db;

/**
 * 我的 → 合伙人管理 / 我的小店.
 * Shop orders are CPS orders whose own sid recorded this shop's entry (link or QR code).
 * They are NOT the partner's invited fans' orders; fans stay in 推广中心.
 * The owner earns 20% of each shop order's remaining net income once the channel's actual net
 * income is confirmed from settlement evidence (see ReferralCommission); until then it is 待对账.
 */
class PartnerService extends BaseApiService
{
    private const PAGE = 20;

    private function shop(): ?array
    {
        return PartnerShop::ofMember((int)$this->site_id, (int)$this->member_id);
    }

    private function requireShop(): array
    {
        $shop = $this->shop();
        if (!$shop) throw new ApiException('还没有开通合伙人店铺');
        return $shop;
    }

    private function ordersQuery(int $shopId)
    {
        return Db::name('baijia_cps_order')->where('site_id', $this->site_id)->where('shop_id', $shopId);
    }

    public function overview(): array
    {
        $shop = $this->shop();
        if (!$shop) return ['shop' => null];
        $shopId = (int)$shop['id'];
        $todayStart = strtotime(date('Y-m-d 00:00:00'));
        $todayOrders = (int)$this->ordersQuery($shopId)
            ->whereIn('status', [N::PAID, N::PENDING, N::SETTLED])
            ->where('pay_time', '>=', $todayStart)
            ->count();
        $creditedShop = (float)$this->ordersQuery($shopId)
            ->where('shop_owner_id', $this->member_id)
            ->where('shop_rate', '>', 0)
            ->where('shop_credited', 1)
            ->sum('shop_credited_amount');
        $member = Db::name('member')->where('site_id', $this->site_id)->where('member_id', $this->member_id)
            ->field('commission')->find() ?: [];
        $buttons = Db::name('baijia_partner_button')
            ->where('site_id', $this->site_id)->where('shop_id', $shopId)
            ->order('sort asc, id asc')->select()->toArray();
        $goods = Db::name('baijia_partner_goods')
            ->where('site_id', $this->site_id)->where('shop_id', $shopId)
            ->order('id desc')->select()->toArray();

        return ['shop' => [
            'id' => $shopId,
            'shop_name' => (string)$shop['shop_name'],
            'avatar' => (string)($shop['avatar'] ?? ''),
            'intro' => (string)($shop['intro'] ?? ''),
            'region' => (string)($shop['region'] ?? ''),
            'address' => (string)($shop['address'] ?? ''),
            'wechat' => (string)($shop['wechat'] ?? ''),
            'phone' => (string)($shop['phone'] ?? ''),
            'business_hours' => (string)($shop['business_hours'] ?? ''),
            'status' => (int)$shop['status'],
            'bound_at' => date('Y-m-d', (int)$shop['create_time']),
            'today_orders' => $todayOrders,
            'total_commission' => number_format($creditedShop, 2, '.', ''),
            'withdrawable' => number_format((float)($member['commission'] ?? 0), 2, '.', ''),
            'buttons' => $buttons,
            'goods' => $goods,
        ]];
    }

    public function saveSettings(array $input): array
    {
        $shop = $this->requireShop();
        $limits = [
            'shop_name' => 60,
            'avatar' => 255,
            'intro' => 255,
            'region' => 120,
            'address' => 255,
            'wechat' => 64,
            'phone' => 32,
            'business_hours' => 64,
        ];
        $updates = [];
        foreach ($limits as $field => $max) {
            if (array_key_exists($field, $input) && $input[$field] !== null) {
                $val = mb_substr(trim((string)$input[$field]), 0, $max);
                if ($field === 'shop_name' && $val === '') continue;
                $updates[$field] = $val;
            }
        }
        if ($updates) {
            $updates['update_time'] = time();
            Db::name('baijia_partner_shop')
                ->where('site_id', $this->site_id)
                ->where('id', (int)$shop['id'])
                ->update($updates);
        }
        return $this->overview();
    }

    public function buttons(): array
    {
        $shop = $this->shop();
        if (!$shop) return ['list' => []];
        $list = Db::name('baijia_partner_button')
            ->where('site_id', $this->site_id)->where('shop_id', (int)$shop['id'])
            ->order('sort asc, id asc')->select()->toArray();
        return ['list' => $list];
    }

    public function saveButton(array $input): array
    {
        $shop = $this->requireShop();
        $name = mb_substr(trim((string)($input['name'] ?? '')), 0, 24);
        if ($name === '') throw new ApiException('请输入按钮名称');
        $linkUrl = mb_substr(trim((string)($input['link_url'] ?? '')), 0, 255);
        if ($linkUrl === '') throw new ApiException('请选择跳转链接');
        $data = [
            'name' => $name,
            'icon' => mb_substr(trim((string)($input['icon'] ?? '')), 0, 255),
            'link_title' => mb_substr(trim((string)($input['link_title'] ?? '')), 0, 64),
            'link_url' => $linkUrl,
            'visible' => (int)($input['visible'] ?? 1) ? 1 : 0,
            'sort' => (int)($input['sort'] ?? 0),
            'update_time' => time(),
        ];
        $id = (int)($input['id'] ?? 0);
        if ($id > 0) {
            $exists = Db::name('baijia_partner_button')
                ->where('site_id', $this->site_id)->where('shop_id', (int)$shop['id'])->where('id', $id)->find();
            if (!$exists) throw new ApiException('按钮不存在');
            Db::name('baijia_partner_button')->where('id', $id)->update($data);
        } else {
            $count = Db::name('baijia_partner_button')
                ->where('site_id', $this->site_id)->where('shop_id', (int)$shop['id'])->count();
            if ($count >= 12) throw new ApiException('最多添加 12 个业务按钮');
            $data['site_id'] = (int)$this->site_id;
            $data['shop_id'] = (int)$shop['id'];
            $data['create_time'] = time();
            $id = (int)Db::name('baijia_partner_button')->insertGetId($data);
        }
        return ['id' => $id, 'list' => $this->buttons()['list']];
    }

    public function deleteButton(int $id): array
    {
        $shop = $this->requireShop();
        if ($id > 0) {
            Db::name('baijia_partner_button')
                ->where('site_id', $this->site_id)
                ->where('shop_id', (int)$shop['id'])
                ->where('id', $id)
                ->delete();
        }
        return $this->buttons();
    }

    public function goods(): array
    {
        $shop = $this->shop();
        if (!$shop) return ['list' => []];
        $list = Db::name('baijia_partner_goods')
            ->where('site_id', $this->site_id)->where('shop_id', (int)$shop['id'])
            ->order('id desc')->select()->toArray();
        return ['list' => $list];
    }

    public function saveGoods(array $input): array
    {
        $shop = $this->requireShop();
        $items = $input['items'] ?? [];
        if (!is_array($items)) throw new ApiException('商品参数格式错误');
        $shopId = (int)$shop['id'];
        $now = time();

        Db::transaction(function () use ($shopId, $items, $now) {
            Db::name('baijia_partner_goods')
                ->where('site_id', $this->site_id)->where('shop_id', $shopId)->delete();
            $seen = [];
            $rows = [];
            foreach (array_slice($items, 0, 50) as $it) {
                if (!is_array($it)) continue;
                $itemId = mb_substr(trim((string)($it['item_id'] ?? '')), 0, 64);
                $title = mb_substr(trim((string)($it['title'] ?? '')), 0, 255);
                if ($itemId === '' || $title === '') continue;
                $source = in_array((string)($it['source'] ?? 'meituan'), ['meituan', 'jtk'], true)
                    ? (string)$it['source'] : 'meituan';
                $key = $source . ':' . $itemId;
                if (isset($seen[$key])) continue;
                $seen[$key] = true;

                // Store only validated link-conversion parameters so payload is always valid JSON.
                $rawPayload = $it['payload'] ?? [];
                if (is_string($rawPayload)) $rawPayload = json_decode($rawPayload, true) ?: [];
                $linkMeta = ['id' => $itemId];
                if ($source === 'meituan' && is_array($rawPayload)) {
                    $platform = isset($rawPayload['platform']) ? (int)$rawPayload['platform'] : 0;
                    $bizLine = array_key_exists('biz_line', $rawPayload) && $rawPayload['biz_line'] !== '' && $rawPayload['biz_line'] !== null
                        ? (int)$rawPayload['biz_line'] : null;
                    if (!preg_match('/^[A-Za-z0-9_]{1,200}$/D', $itemId) || !in_array($platform, [1, 2], true)
                        || ($platform === 2 && !in_array($bizLine, [1, 2, 3, 4], true))
                        || ($platform === 1 && !in_array($bizLine, [null, 1, 5], true))) {
                        continue;
                    }
                    $linkMeta = ['id' => $itemId, 'platform' => $platform, 'biz_line' => $bizLine];
                }

                $rows[] = [
                    'site_id' => (int)$this->site_id,
                    'shop_id' => $shopId,
                    'source' => $source,
                    'item_id' => $itemId,
                    'title' => $title,
                    'cover' => mb_substr(trim((string)($it['cover'] ?? '')), 0, 500),
                    'price' => round(max(0, (float)($it['price'] ?? 0)), 2),
                    'origin_price' => round(max(0, (float)($it['origin_price'] ?? 0)), 2),
                    'sales' => max(0, (int)($it['sales'] ?? 0)),
                    'payload' => json_encode($linkMeta, JSON_UNESCAPED_UNICODE),
                    'create_time' => $now,
                ];
            }
            if ($rows) Db::name('baijia_partner_goods')->insertAll($rows);
        });

        return $this->goods();
    }

    public function orders(array $input): array
    {
        $shop = $this->shop();
        $page = max(1, (int)($input['page'] ?? 1));
        if (!$shop) return ['shop' => null, 'list' => [], 'total' => 0, 'page' => $page, 'has_more' => false];
        $query = $this->ordersQuery((int)$shop['id']);
        $tab = (string)($input['tab'] ?? '');
        if ($tab === 'pending') $query->whereIn('status', [N::PAID, N::PENDING]);
        elseif ($tab === 'settled') $query->where('status', N::SETTLED);
        elseif ($tab === 'invalid') $query->where('status', N::INVALID);
        else $query->whereIn('status', [N::PAID, N::PENDING, N::SETTLED, N::INVALID]);
        $total = (clone $query)->count();
        // No buyer identity is exposed to the shop owner.
        $rows = $query->field('id, source, title, act_name, pay_amount, status, pay_time, member_id, shop_owner_id, shop_rate, shop_hold, shop_commission, shop_credited, shop_credited_amount')
            ->order('pay_time desc, id desc')->page($page, self::PAGE)->select()->toArray();
        $states = [N::PAID => '已付款', N::PENDING => '待结算', N::SETTLED => '已结算', N::INVALID => '已失效'];
        foreach ($rows as &$row) {
            $row['status_name'] = $states[(int)$row['status']] ?? '';
            $row['source_name'] = $row['source'] === 'meituan' ? '美团' : '聚推客';
            $row['title'] = $row['title'] ?: $row['act_name'];
            $row['pay_time'] = $row['pay_time'] ? date('Y-m-d H:i', (int)$row['pay_time']) : '';
            $row['reward'] = $this->reward($row);
            unset($row['act_name'], $row['member_id'], $row['shop_owner_id'], $row['shop_rate'], $row['shop_hold'], $row['shop_commission'], $row['shop_credited'], $row['shop_credited_amount']);
        }
        return ['shop' => ['id' => (int)$shop['id']], 'list' => $rows, 'total' => $total, 'page' => $page,
            'has_more' => $page * self::PAGE < $total];
    }

    /** The shop reward state of one order, as the owner sees it. */
    private function reward(array $row): array
    {
        $money = fn($v) => number_format((float)$v, 2, '.', '');
        if ((int)$row['shop_owner_id'] !== (int)$this->member_id || (float)$row['shop_rate'] <= 0) return ['state' => 'none', 'text' => '无店铺奖励', 'amount' => '0.00'];
        if ((int)$row['shop_credited'] === 2) return ['state' => 'reversed', 'text' => '已扣回', 'amount' => '0.00'];
        if ((int)$row['status'] === N::INVALID) return ['state' => 'none', 'text' => '订单失效，无奖励', 'amount' => '0.00'];
        if ((int)$row['member_id'] === (int)$row['shop_owner_id']) return ['state' => 'self', 'text' => '自购订单，无店铺奖励', 'amount' => '0.00'];
        if ((int)$row['shop_hold'] === CpsOrderService::HOLD_NET) return ['state' => 'reconcile', 'text' => '待对账', 'amount' => $money($row['shop_credited_amount'])];
        if ((int)$row['shop_credited'] === 1) return ['state' => 'credited', 'text' => '已入账', 'amount' => $money($row['shop_credited_amount'])];
        return ['state' => 'pending', 'text' => '待结算', 'amount' => $money($row['shop_commission'])];
    }

    public function income(): array
    {
        $shop = $this->shop();
        if (!$shop) return ['shop' => null];
        $query = $this->ordersQuery((int)$shop['id']);
        $stat = fn(array $states) => [
            'orders' => (clone $query)->whereIn('status', $states)->count(),
            'turnover' => number_format((float)(clone $query)->whereIn('status', $states)->sum('pay_amount'), 2, '.', ''),
        ];
        // Rewards are the owner's own: orders attributed to this shop while they owned it, under the released rule.
        $mine = (clone $query)->where('shop_owner_id', $this->member_id)->where('shop_rate', '>', 0);
        $live = (clone $mine)->whereIn('status', [N::PAID, N::PENDING, N::SETTLED]);
        $money = fn($v) => number_format((float)$v, 2, '.', '');
        return [
            'shop' => ['id' => (int)$shop['id']],
            'pending' => $stat([N::PAID, N::PENDING]),
            'settled' => $stat([N::SETTLED]),
            'invalid' => $stat([N::INVALID]),
            'revenue' => [
                'rule_confirmed' => true,
                'rate' => ReferralCommission::SHOP_RATE,
                // Equals the sum of this member's cps_shop minus cps_shop_refund ledger entries.
                'credited' => $money((clone $mine)->where('shop_credited', 1)->sum('shop_credited_amount')),
                'pending' => $money((clone $live)->where('shop_hold', CpsOrderService::HOLD_NONE)->whereIn('status', [N::PAID, N::PENDING])->sum('shop_commission')),
                'reconcile_orders' => (clone $live)->where('shop_hold', CpsOrderService::HOLD_NET)->count(),
                'note' => '店铺奖励 = （渠道实际结算净收入 − 买家返利 − 邀请奖励）× 20%，不为正时为 0。渠道净收入按结算账单逐单核对，核对前显示待对账；订单失效后扣回',
            ],
        ];
    }

    /** Mini program code that opens the home page as this shop's entry (scene shop-{id}). */
    public function qrcode(): array
    {
        $shop = $this->shop();
        if (!$shop || (int)$shop['status'] !== PartnerShop::ACTIVE) throw new ApiException('店铺未开通或已停用');
        $dir = 'upload/baijia/shop';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $path = $dir . '/' . (int)$this->site_id . '_' . (int)$shop['id'] . '.png';
        if (!is_file($path)) {
            (new CoreWeappService())->qrcode((int)$this->site_id, 'addon/baijia_tools/pages/home/index',
                [['key' => 'shop', 'value' => (int)$shop['id']]], $path);
        }
        return ['shop_id' => (int)$shop['id'], 'shop_name' => $shop['shop_name'], 'qrcode' => image_to_base64($path)];
    }
}
