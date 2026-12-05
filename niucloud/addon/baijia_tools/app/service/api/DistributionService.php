<?php
namespace addon\baijia_tools\app\service\api;

use core\base\BaseApiService;
use addon\baijia_tools\app\service\core\ReferralCommission;
use think\facade\Db;

/**
 * Referral reporting from each order's fixed inviters: direct (promoter_id) and, once a
 * second-level rate applies to the order, the direct inviter's inviter (promoter2_id).
 */
class DistributionService extends BaseApiService
{
    private function fansQuery()
    {
        return Db::name('member')->where('site_id', $this->site_id)
            ->where('pid', $this->member_id)->where('is_del', 0)->where('delete_time', 0);
    }

    private function ordersQuery()
    {
        return Db::name('baijia_cps_order')->where('site_id', $this->site_id)
            ->where('promoter_id', $this->member_id);
    }

    /** Orders on which this member is the direct inviter, or a second-level inviter with a rate. */
    private function rewardOrdersQuery()
    {
        $me = (int)$this->member_id;
        return Db::name('baijia_cps_order')->where('site_id', $this->site_id)
            ->where(fn($q) => $q->where('promoter_id', $me)->whereOr(fn($w) => $w->where('promoter2_id', $me)->where('promoter2_rate', '>', 0)));
    }

    public function summary(): array
    {
        $orders = $this->ordersQuery()->where('status', 'in', [1, 2, 3]);
        $promotion = $this->ordersQuery();
        $level2 = Db::name('baijia_cps_order')->where('site_id', $this->site_id)->where('promoter2_id', $this->member_id)->where('promoter2_rate', '>', 0);
        return [
            'promotion_rate' => ReferralCommission::RATE,
            'level2_rate' => ReferralCommission::LEVEL2_RATE,
            'level2_credited' => number_format((float)(clone $level2)->where('promoter2_credited', 1)->sum('promoter2_credited_amount'), 2, '.', ''),
            'level2_pending' => number_format((float)(clone $level2)->where('status', 'in', [1, 2])->where('promoter2_credited', 0)->sum('promoter2_commission'), 2, '.', ''),
            'promotion_credited' => number_format((float)(clone $promotion)->where('promoter_credited', 1)->sum('promoter_credited_amount'), 2, '.', ''),
            'promotion_pending' => number_format((float)(clone $promotion)->where('status', 'in', [1, 2])->where('promoter_credited', 0)->sum('promoter_commission'), 2, '.', ''),
            'fans' => $this->fansQuery()->count(),
            'paying_fans' => (clone $orders)->group('member_id')->count(),
            'orders' => (clone $orders)->count(),
            'turnover' => number_format((float)(clone $orders)->sum('pay_amount'), 2, '.', ''),
        ];
    }

    public function fans(array $input): array
    {
        $page = max(1, (int)($input['page'] ?? 1));
        $query = $this->fansQuery();
        $total = (clone $query)->count();
        // No phone, openid, address or other private account fields are returned.
        $rows = $query->field('member_id, member_no, create_time')
            ->order('member_id desc')->page($page, 20)->select()->toArray();
        foreach ($rows as &$row) $row['create_time'] = date('Y-m-d', (int)$row['create_time']);
        return ['list' => $rows, 'total' => $total, 'page' => $page, 'has_more' => $page * 20 < $total];
    }

    public function orders(array $input): array
    {
        $page = max(1, (int)($input['page'] ?? 1));
        $query = $this->rewardOrdersQuery();
        $tab = (string)($input['tab'] ?? '');
        if ($tab === 'pending') $query->where('status', 'in', [1, 2]);
        if ($tab === 'settled') $query->where('status', 3);
        if ($tab === 'invalid') $query->where('status', 4);
        $total = (clone $query)->count();
        $rows = $query->field('id, source, title, act_name, pay_amount, status, pay_time, commission, promoter_id, promoter_commission, promoter_credited, promoter_credited_amount, promoter2_commission, promoter2_credited, promoter2_credited_amount')
            ->order('pay_time desc, id desc')->page($page, 20)->select()->toArray();
        $states = [0 => '未付款', 1 => '已付款', 2 => '待结算', 3 => '已结算', 4 => '已失效'];
        foreach ($rows as &$row) {
            // Show the viewer's own reward on each order, labelled with its level.
            $row['level'] = (int)$row['promoter_id'] === (int)$this->member_id ? 1 : 2;
            if ($row['level'] === 2) {
                foreach (['commission', 'credited', 'credited_amount'] as $key) $row['promoter_' . $key] = $row['promoter2_' . $key];
            }
            unset($row['promoter_id'], $row['promoter2_commission'], $row['promoter2_credited'], $row['promoter2_credited_amount']);
            $row['status_name'] = $states[(int)$row['status']] ?? '';
            $row['source_name'] = $row['source'] === 'meituan' ? '美团' : '聚推客';
            $row['pay_time'] = $row['pay_time'] ? date('Y-m-d H:i', (int)$row['pay_time']) : '';
        }
        return ['list' => $rows, 'total' => $total, 'page' => $page, 'has_more' => $page * 20 < $total];
    }
}
