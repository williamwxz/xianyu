<?php
namespace addon\baijia_tools\app\service\api;

use addon\baijia_tools\app\service\core\CpsOrderNormalizer as N;
use addon\baijia_tools\app\service\core\CpsOrderService;
use addon\baijia_tools\app\service\core\ReferralCommission;
use addon\baijia_tools\app\service\core\PartnerShop;
use app\service\core\weapp\CoreWeappService;
use core\base\BaseApiService;
use core\exception\ApiException;
use think\facade\Db;

/**
 * 我的 → 合伙人管理. Shop orders are CPS orders whose own sid recorded this shop's entry
 * (link or QR code). They are NOT the partner's invited fans' orders; fans stay in 推广中心.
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

    private function ordersQuery(int $shopId)
    {
        return Db::name('baijia_cps_order')->where('site_id', $this->site_id)->where('shop_id', $shopId);
    }

    public function overview(): array
    {
        $shop = $this->shop();
        if (!$shop) return ['shop' => null];
        return ['shop' => [
            'id' => (int)$shop['id'], 'shop_name' => $shop['shop_name'], 'status' => (int)$shop['status'],
            'bound_at' => date('Y-m-d', (int)$shop['create_time']),
        ]];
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
        $rows = $query->field('id, source, title, act_name, pay_amount, status, pay_time, shop_owner_id, shop_rate, shop_hold, shop_commission, shop_credited, shop_credited_amount')
            ->order('pay_time desc, id desc')->page($page, self::PAGE)->select()->toArray();
        $states = [N::PAID => '已付款', N::PENDING => '待结算', N::SETTLED => '已结算', N::INVALID => '已失效'];
        foreach ($rows as &$row) {
            $row['status_name'] = $states[(int)$row['status']] ?? '';
            $row['source_name'] = $row['source'] === 'meituan' ? '美团' : '聚推客';
            $row['title'] = $row['title'] ?: $row['act_name'];
            $row['pay_time'] = $row['pay_time'] ? date('Y-m-d H:i', (int)$row['pay_time']) : '';
            $row['reward'] = $this->reward($row);
            unset($row['act_name'], $row['shop_owner_id'], $row['shop_rate'], $row['shop_hold'], $row['shop_commission'], $row['shop_credited'], $row['shop_credited_amount']);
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
        if ((int)$row['shop_hold'] === CpsOrderService::HOLD_SELF) return ['state' => 'self', 'text' => '自购订单，店铺奖励待平台确认', 'amount' => $money($row['shop_credited_amount'])];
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
                'self_orders' => (clone $live)->where('shop_hold', CpsOrderService::HOLD_SELF)->count(),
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
