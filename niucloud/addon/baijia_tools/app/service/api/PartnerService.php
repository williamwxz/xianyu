<?php
namespace addon\baijia_tools\app\service\api;

use addon\baijia_tools\app\service\core\CpsOrderNormalizer as N;
use addon\baijia_tools\app\service\core\PartnerShop;
use app\service\core\weapp\CoreWeappService;
use core\base\BaseApiService;
use core\exception\ApiException;
use think\facade\Db;

/**
 * 我的 → 合伙人管理. Shop orders are CPS orders whose own sid recorded this shop's entry
 * (link or QR code). They are NOT the partner's invited fans' orders; fans stay in 推广中心.
 * The shop owner's revenue rate is not approved yet, so nothing is credited for shops:
 * income reports settlement states of shop orders only.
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
        $rows = $query->field('id, source, title, act_name, pay_amount, status, pay_time')
            ->order('pay_time desc, id desc')->page($page, self::PAGE)->select()->toArray();
        $states = [N::PAID => '已付款', N::PENDING => '待结算', N::SETTLED => '已结算', N::INVALID => '已失效'];
        foreach ($rows as &$row) {
            $row['status_name'] = $states[(int)$row['status']] ?? '';
            $row['source_name'] = $row['source'] === 'meituan' ? '美团' : '聚推客';
            $row['title'] = $row['title'] ?: $row['act_name'];
            $row['pay_time'] = $row['pay_time'] ? date('Y-m-d H:i', (int)$row['pay_time']) : '';
            unset($row['act_name']);
        }
        return ['shop' => ['id' => (int)$shop['id']], 'list' => $rows, 'total' => $total, 'page' => $page,
            'has_more' => $page * self::PAGE < $total];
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
        return [
            'shop' => ['id' => (int)$shop['id']],
            'pending' => $stat([N::PAID, N::PENDING]),
            'settled' => $stat([N::SETTLED]),
            'invalid' => $stat([N::INVALID]),
            // Rate and the shop-owner-is-also-inviter rule are pending; nothing is credited for shops.
            'revenue' => ['rule_confirmed' => false, 'credited' => '0.00', 'note' => '店主收益比例待平台确认，确认前不入账'],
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
