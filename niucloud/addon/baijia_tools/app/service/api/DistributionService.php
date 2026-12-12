<?php
namespace addon\baijia_tools\app\service\api;

use addon\baijia_tools\app\service\core\PartnerShop;
use addon\baijia_tools\app\service\core\ReferralCommission;
use addon\baijia_tools\app\service\core\ReferrerBinder;
use app\service\core\weapp\CoreWeappService;
use core\base\BaseApiService;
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

    private function level2FansQuery(array $level1Ids)
    {
        $query = Db::name('member')->where('site_id', $this->site_id)
            ->where('is_del', 0)->where('delete_time', 0);
        if (!$level1Ids) return $query->where('member_id', 0);
        return $query->whereIn('pid', $level1Ids);
    }

    private function ordersQuery()
    {
        return Db::name('baijia_cps_order')->where('site_id', $this->site_id)
            ->where('promoter_id', $this->member_id);
    }

    /** Orders on which this member is the direct inviter, or a second-level inviter with a rate. */
    private function rewardOrdersQuery(int $level = 0)
    {
        $me = (int)$this->member_id;
        $base = Db::name('baijia_cps_order')->where('site_id', $this->site_id);
        if ($level === 1) return $base->where('promoter_id', $me);
        if ($level === 2) return $base->where('promoter2_id', $me)->where('promoter2_rate', '>', 0);
        return $base->where(fn($q) => $q->where('promoter_id', $me)->whereOr(fn($w) => $w->where('promoter2_id', $me)->where('promoter2_rate', '>', 0)));
    }

    public function summary(): array
    {
        $orders = $this->ordersQuery()->where('status', 'in', [1, 2, 3]);
        $promotion = $this->ordersQuery();
        $level2 = Db::name('baijia_cps_order')->where('site_id', $this->site_id)->where('promoter2_id', $this->member_id)->where('promoter2_rate', '>', 0);

        $level1Ids = $this->fansQuery()->column('member_id');
        $level1Count = count($level1Ids);
        $level2Ids = $level1Ids ? $this->level2FansQuery($level1Ids)->column('member_id') : [];
        $level2Count = count($level2Ids);

        $level1Dist = $level1Ids
            ? (int)Db::name('member')->where('site_id', $this->site_id)->where('is_del', 0)->where('delete_time', 0)->whereIn('pid', $level1Ids)->group('pid')->count()
            : 0;
        $level2Dist = $level2Ids
            ? (int)Db::name('member')->where('site_id', $this->site_id)->where('is_del', 0)->where('delete_time', 0)->whereIn('pid', $level2Ids)->group('pid')->count()
            : 0;

        $p1Credited = (float)(clone $promotion)->where('promoter_credited', 1)->sum('promoter_credited_amount');
        $p1Pending = (float)(clone $promotion)->where('status', 'in', [1, 2])->where('promoter_credited', 0)->sum('promoter_commission');
        $p2Credited = (float)(clone $level2)->where('promoter2_credited', 1)->sum('promoter2_credited_amount');
        $p2Pending = (float)(clone $level2)->where('status', 'in', [1, 2])->where('promoter2_credited', 0)->sum('promoter2_commission');

        $member = Db::name('member')->where('site_id', $this->site_id)->where('member_id', $this->member_id)
            ->field('commission')->find() ?: [];
        $shop = PartnerShop::ofMember((int)$this->site_id, (int)$this->member_id);
        $profile = (new MemberProfileService())->get();

        return [
            'promotion_rate' => ReferralCommission::RATE,
            'level2_rate' => ReferralCommission::LEVEL2_RATE,
            'level2_credited' => number_format($p2Credited, 2, '.', ''),
            'level2_pending' => number_format($p2Pending, 2, '.', ''),
            'promotion_credited' => number_format($p1Credited, 2, '.', ''),
            'promotion_pending' => number_format($p1Pending, 2, '.', ''),
            'total_commission' => number_format($p1Credited + $p2Credited, 2, '.', ''),
            'withdrawable' => number_format((float)($member['commission'] ?? 0), 2, '.', ''),
            'fans' => $level1Count,
            'level1_fans' => $level1Count,
            'level2_fans' => $level2Count,
            'level1_distributors' => $level1Dist,
            'level2_distributors' => $level2Dist,
            'paying_fans' => (clone $orders)->group('member_id')->count(),
            'orders' => (clone $orders)->count(),
            'turnover' => number_format((float)(clone $orders)->sum('pay_amount'), 2, '.', ''),
            'has_shop' => (bool)$shop,
            'mentor' => $profile['mentor'],
            'profile' => [
                'wechat_no' => $profile['wechat_no'],
                'birthday' => $profile['birthday'],
            ],
        ];
    }

    public function fans(array $input): array
    {
        $page = max(1, (int)($input['page'] ?? 1));
        $level = (int)($input['level'] ?? 1);
        if ($level === 2) {
            $level1Ids = $this->fansQuery()->column('member_id');
            $query = $this->level2FansQuery($level1Ids);
        } else {
            $level = 1;
            $query = $this->fansQuery();
        }
        $total = (clone $query)->count();
        // Level 1 shows direct invitees' display nickname/avatar; level 2 masks nickname and omits avatar.
        // No phone, openid, address or other private account fields are returned.
        $fields = $level === 2 ? 'member_id, member_no, nickname, create_time' : 'member_id, member_no, nickname, headimg, create_time';
        $rows = $query->field($fields)
            ->order('member_id desc')->page($page, 20)->select()->toArray();
        foreach ($rows as &$row) {
            $row['create_time'] = date('Y-m-d', (int)$row['create_time']);
            $row['level'] = $level;
            if ($level === 2) {
                $name = trim((string)($row['nickname'] ?? ''));
                $row['nickname'] = $name !== '' ? mb_substr($name, 0, 1) . '***' : '的确省用户';
                $row['headimg'] = '';
            }
        }
        return ['list' => $rows, 'total' => $total, 'page' => $page, 'has_more' => $page * 20 < $total];
    }

    public function orders(array $input): array
    {
        $page = max(1, (int)($input['page'] ?? 1));
        $level = (int)($input['level'] ?? 0);
        if (!in_array($level, [0, 1, 2], true)) $level = 0;
        $query = $this->rewardOrdersQuery($level);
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

    /** Mini program invite code opening home page with scene mid-{member_id}. */
    public function qrcode(): array
    {
        $dir = 'upload/baijia/invite';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $path = $dir . '/' . (int)$this->site_id . '_' . (int)$this->member_id . '.png';
        if (!is_file($path)) {
            (new CoreWeappService())->qrcode(
                (int)$this->site_id,
                'addon/baijia_tools/pages/home/index',
                [['key' => 'mid', 'value' => (int)$this->member_id]],
                $path
            );
        }
        return ['member_id' => (int)$this->member_id, 'qrcode' => image_to_base64($path)];
    }

    public function bindReferrer(int $pid): array
    {
        return ReferrerBinder::bindIfUnbound((int)$this->site_id, (int)$this->member_id, $pid);
    }
}
