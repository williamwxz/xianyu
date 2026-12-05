<?php
namespace addon\baijia_tools\app\service\core;

use app\service\core\member\CoreMemberAccountService;
use core\exception\CommonException;
use GuzzleHttp\Client;
use RuntimeException;
use think\facade\Cache;
use think\facade\Db;
use think\facade\Log;

/**
 * Pulls 聚推客 / 美团 orders by update time, upserts them, and credits member rebates once settled.
 * Idempotent: (source, order_sn) is unique and crediting flips `credited` with a guarded update.
 */
class CpsOrderService
{
    private const TABLE = 'baijia_cps_order';
    private const OVERLAP = 900;        // re-read 15 min each run so late updates are not missed
    private const FIRST_LOOKBACK = 86400 * 3;
    private const MAX_CATCHUP = 86400 * 2; // per run; the next run continues

    public function rate(): float
    {
        return (float)env('CPS.MEMBER_RATE', 0.5);
    }

    /** @return array per-source counts */
    public function sync(?int $now = null): array
    {
        $now = $now ?? time();
        $result = [];
        foreach (['jtk', 'meituan'] as $source) {
            $key = 'baijia_cps_synced_' . $source;
            $last = (int)Cache::get($key, 0) ?: $now - self::FIRST_LOOKBACK;
            $start = $last - self::OVERLAP;
            $end = min($now, $start + self::MAX_CATCHUP);
            try {
                $count = 0;
                // both upstreams cap the window; 聚推客 at 1 hour
                for ($from = $start; $from < $end; $from += 3600) {
                    $to = min($end, $from + 3600);
                    foreach ($source === 'jtk' ? $this->fetchJtk($from, $to) : $this->fetchMeituan($from, $to) as $order) {
                        $row = $source === 'jtk' ? CpsOrderNormalizer::jtk($order, $this->rate()) : CpsOrderNormalizer::meituan($order, $this->rate());
                        if ($row && $this->save($row)) $count++;
                    }
                }
                Cache::set($key, $end);
                $result[$source] = $count;
            } catch (\Throwable $e) {
                // keep the cursor so the window is retried next run
                Log::write('baijia cps sync ' . $source . ' failed: ' . $e->getMessage());
                $result[$source] = 'error';
            }
        }
        return $result;
    }

    public function save(array $row): bool
    {
        $now = time();
        $row['shop_id'] = (int)($row['shop_id'] ?? 0);
        Db::startTrans();
        try {
            $existing = Db::name(self::TABLE)->where(['source' => $row['source'], 'order_sn' => $row['order_sn']])->lock(true)->find();
            if ($existing) {
                // Ignore out-of-order upstream events and freeze the attributed buyer.
                if ($row['upstream_update_time'] > 0 && $row['upstream_update_time'] < (int)$existing['upstream_update_time']) {
                    Db::commit();
                    return true;
                }
                if ((int)$existing['member_id'] > 0) {
                    foreach (['site_id', 'member_id', 'sid'] as $key) $row[$key] = $existing[$key];
                }
                if ((int)$existing['status'] === CpsOrderNormalizer::INVALID) $row['status'] = CpsOrderNormalizer::INVALID;
                elseif ((int)$existing['status'] === CpsOrderNormalizer::SETTLED && in_array($row['status'], [0, 1, 2], true)) $row['status'] = CpsOrderNormalizer::SETTLED;
                // Inviters are fixed when the order is first attributed to a buyer, independent of
                // the shop entry; rows attributed before the rules were released never gain one.
                if ((int)$existing['member_id'] <= 0 && (int)$row['member_id'] > 0) $row = $this->attributeInviters($row);
                else foreach (self::INVITER_FIELDS as $key) $row[$key] = $existing[$key];
                // The shop entry recorded first stays with the order, with its owner and rate.
                if ((int)$existing['shop_id'] > 0) foreach (self::SHOP_FIELDS as $key) $row[$key] = $existing[$key];
                else $row = $this->attributeShop($row);
                // a rebate that was already paid out is never recalculated
                if ((int)$existing['credited'] !== 0) $row['member_commission'] = $existing['member_commission'];
                // Confirmed net income belongs to the commission it was confirmed for; a changed
                // commission (e.g. partial refund) holds the shop reward until re-confirmed.
                $sameCommission = ReferralCommission::cents($row['commission']) === ReferralCommission::cents($existing['commission']);
                foreach (self::NET_FIELDS as $key) $row[$key] = $existing[$key];
                if (!$sameCommission) $row['net_confirmed'] = 0;
                $row = $this->shopAmounts($this->promotionAmounts($row));
                Db::name(self::TABLE)->where('id', $existing['id'])->update(array_merge($row, ['update_time' => $now]));
                $id = (int)$existing['id'];
                $credited = (int)$existing['credited'];
            } else {
                $row = $this->shopAmounts($this->promotionAmounts($this->attributeShop($this->attributeInviters($row))));
                $id = (int)Db::name(self::TABLE)->insertGetId(array_merge($row, ['credited' => 0, 'create_time' => $now, 'update_time' => $now]));
                $credited = 0;
            }
            $this->lockRecipients($row);
            $action = CpsOrderNormalizer::creditAction($row, $credited);
            if ($action === 'credit') $this->credit($id, $row);
            if ($action === 'reverse') $this->reverse($id, $row);
            $this->settleRewards($id, $row, $existing ?: []);
            Db::commit();
            return true;
        } catch (\Throwable $e) {
            Db::rollback();
            if ($e instanceof CommonException && $e->getMessage() === 'ACCOUNT_INSUFFICIENT') {
                Log::warning('CPS reversal needs manual reconciliation: ' . $row['source'] . '/' . $row['order_sn']);
                return false;
            }
            Log::write('baijia cps order ' . $row['source'] . ':' . $row['order_sn'] . ' not saved: ' . $e->getMessage());
            // Keep the sync cursor unchanged so failed credits/refunds are retried.
            throw $e;
        }
    }

    /**
     * Records the channel's actual net settleable income for one order from settlement evidence
     * (bill number or statement file) and settles or adjusts its shop reward. Repeating the same
     * confirmation changes nothing; a corrected value adjusts the reward by the difference.
     * @return array the order's reward state after confirmation
     */
    public function confirmNet(int $siteId, string $source, string $orderSn, $netIncome, string $evidence): array
    {
        $evidence = trim($evidence);
        if ($evidence === '' || mb_strlen($evidence) > 255) throw new CommonException('请填写结算凭据（账单号或对账文件），最多 255 字');
        if (!is_numeric($netIncome) || (float)$netIncome < 0) throw new CommonException('净收入需为不小于 0 的金额');
        Db::startTrans();
        try {
            $row = Db::name(self::TABLE)->where(['site_id' => $siteId, 'source' => $source, 'order_sn' => $orderSn])->lock(true)->find();
            if (!$row) throw new CommonException('订单不存在');
            if ((int)$row['status'] === CpsOrderNormalizer::INVALID) throw new CommonException('订单已失效，无需确认净收入');
            $cents = ReferralCommission::cents($netIncome);
            if ($cents > ReferralCommission::cents($row['commission'])) throw new CommonException('净收入不能高于平台佣金');
            $existing = $row;
            if (!((int)$row['net_confirmed'] === 1 && ReferralCommission::cents($row['net_income']) === $cents)) {
                $row = $this->shopAmounts(array_merge($row, ['net_income' => $cents / 100.0, 'net_confirmed' => 1,
                    'net_evidence' => $evidence, 'net_confirmed_time' => time()]));
                Db::name(self::TABLE)->where('id', $row['id'])->update(array_intersect_key($row,
                    array_flip(array_merge(self::NET_FIELDS, ['shop_commission', 'shop_hold']))) + ['update_time' => time()]);
                $row['status'] = (int)$row['status'];
                $this->lockRecipients($row);
                $this->settle((int)$row['id'], $row, $existing, 'shop', 'shop_owner_id', (int)$row['shop_hold'] !== 0, '店铺奖励：', 'cps_shop', '店铺奖励扣回：');
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
        return Db::name(self::TABLE)->where('id', $row['id'])
            ->field('id, source, order_sn, status, commission, member_commission, promoter_commission, promoter2_commission, net_income, net_confirmed, shop_commission, shop_hold, shop_credited, shop_credited_amount')
            ->find();
    }

    /** Lock recipient accounts in a stable order before any balance changes. */
    private function lockRecipients(array $row): void
    {
        $ids = array_unique(array_filter([(int)$row['member_id'], (int)$row['promoter_id'], (int)$row['promoter2_id'], (int)$row['shop_owner_id']]));
        if ($ids) Db::name('member')->where('site_id', $row['site_id'])->whereIn('member_id', $ids)->order('member_id')->lock(true)->select();
    }

    private function settleRewards(int $id, array $row, array $existing): void
    {
        $this->settle($id, $row, $existing, 'promoter', 'promoter_id', false, '一级推广奖励：', 'cps_promotion', '推广奖励扣回：');
        $this->settle($id, $row, $existing, 'promoter2', 'promoter2_id', false, '二级推广奖励：', 'cps_promotion_l2', '推广奖励扣回：');
        $this->settle($id, $row, $existing, 'shop', 'shop_owner_id', (int)$row['shop_hold'] !== 0, '店铺奖励：', 'cps_shop', '店铺奖励扣回：');
    }

    /** Direct inviter of the buyer, and that inviter's own inviter; [0, 0] when not applicable. */
    private function inviters(array $row): array
    {
        $site = (int)$row['site_id'];
        $buyer = (int)$row['member_id'];
        if ($site !== ReferralCommission::SITE_ID || $buyer <= 0) return [0, 0];
        $pid = fn(int $member) => (int)Db::name('member')->where(['site_id' => $site, 'member_id' => $member, 'is_del' => 0, 'delete_time' => 0])->value('pid');
        $active = fn(int $member) => Db::name('member')->where(['site_id' => $site, 'member_id' => $member, 'is_del' => 0, 'delete_time' => 0, 'status' => 1])->count() > 0;
        $direct = $pid($buyer);
        if ($direct <= 0 || $direct === $buyer || !$active($direct)) return [0, 0];
        $second = $pid($direct);
        // No self-invite or loop may pay the buyer or the direct inviter twice.
        if ($second <= 0 || in_array($second, [$buyer, $direct], true) || !$active($second)) return [$direct, 0];
        return [$direct, $second];
    }

    private const INVITER_FIELDS = ['promoter_id', 'promoter2_id', 'promoter2_rate'];
    private const SHOP_FIELDS = ['shop_id', 'shop_owner_id', 'shop_rate'];
    private const NET_FIELDS = ['net_income', 'net_confirmed', 'net_evidence', 'net_confirmed_time'];
    public const HOLD_NONE = 0, HOLD_NET = 1, HOLD_SELF = 2;

    /** Fixes both inviters and the second-level rate in force now on this order. */
    private function attributeInviters(array $row): array
    {
        [$row['promoter_id'], $row['promoter2_id']] = $this->inviters($row);
        $row['promoter2_rate'] = $row['promoter2_id'] > 0 ? ReferralCommission::LEVEL2_RATE : 0.0;
        return $row;
    }

    /** Fixes the shop of the order's entry, its owner and the shop rate in force now. */
    private function attributeShop(array $row): array
    {
        // Only a shop of the order's own site can be attributed.
        $shop = $row['shop_id'] > 0 ? Db::name(PartnerShop::TABLE)->where(['id' => $row['shop_id'], 'site_id' => (int)$row['site_id']])->value('member_id') : null;
        $row['shop_id'] = $shop ? (int)$row['shop_id'] : 0;
        $row['shop_owner_id'] = $shop ? (int)$shop : 0;
        $row['shop_rate'] = $shop ? ReferralCommission::SHOP_RATE : 0.0;
        return $row;
    }

    private function promotionAmounts(array $row): array
    {
        $valid = $row['status'] !== CpsOrderNormalizer::INVALID;
        [$row['promoter_commission'], $row['promoter2_commission']] = ReferralCommission::split($row['commission'],
            $valid && $row['promoter_id'] > 0, $row['promoter2_id'] > 0, (float)$row['promoter2_rate']);
        return $row;
    }

    /**
     * Shop reward from the confirmed net income less what this order actually pays the buyer and
     * its inviters. Without settlement evidence the reward waits (待对账); a shop reward on the
     * owner's own purchase is not approved and waits too (自购待确认). Neither is skipped for good.
     */
    private function shopAmounts(array $row): array
    {
        $row['shop_hold'] = self::HOLD_NONE;
        $row['shop_commission'] = 0.0;
        if ((int)$row['shop_owner_id'] <= 0 || (float)$row['shop_rate'] <= 0 || (int)$row['status'] === CpsOrderNormalizer::INVALID) return $row;
        if ((int)$row['shop_owner_id'] === (int)$row['member_id']) $row['shop_hold'] = self::HOLD_SELF;
        elseif ((int)($row['net_confirmed'] ?? 0) !== 1) $row['shop_hold'] = self::HOLD_NET;
        if ((int)($row['net_confirmed'] ?? 0) === 1) {
            $rebate = (int)$row['member_id'] > 0 ? $row['member_commission'] : 0;
            $row['shop_commission'] = ReferralCommission::shop($row['net_income'], $rebate,
                $row['promoter_commission'], $row['promoter2_commission'], (float)$row['shop_rate']);
        }
        return $row;
    }

    /**
     * Credits a reward on settlement and reverses it on invalidation, once per order and role.
     * A held reward is neither credited nor marked; invalidation still reverses what was paid.
     */
    private function settle(int $id, array $row, array $existing, string $level, string $memberKey, bool $held, string $label, string $type, string $refundLabel): void
    {
        $member = (int)$row[$memberKey];
        if ($member <= 0) return;
        $invalid = (int)$row['status'] === CpsOrderNormalizer::INVALID;
        if ($held && !$invalid) return;
        $credited = (int)($existing[$level . '_credited'] ?? 0);
        $paid = (float)($existing[$level . '_credited_amount'] ?? 0);
        $delta = ReferralCommission::delta((int)$row['status'], $credited, $paid, $row[$level . '_commission']);
        if ($delta != 0.0) {
            (new CoreMemberAccountService())->addLog($row['site_id'], $member, 'commission', $delta,
                $delta > 0 ? $type : $type . '_refund',
                ($delta > 0 ? $label : $refundLabel) . mb_substr($row['title'] ?: $row['act_name'], 0, 40), $id);
        }
        if ($invalid) {
            // Mark even zero-value invalid orders terminal to prevent later resurrection.
            Db::name(self::TABLE)->where('id', $id)->update([$level . '_credited' => 2, $level . '_credited_amount' => 0]);
        } elseif ((int)$row['status'] === CpsOrderNormalizer::SETTLED && $credited !== 2) {
            Db::name(self::TABLE)->where('id', $id)->update([$level . '_credited' => 1, $level . '_credited_amount' => $row[$level . '_commission']]);
        }
    }

    private function credit(int $id, array $row): void
    {
        $changed = Db::name(self::TABLE)->where(['id' => $id, 'credited' => 0])->update(['credited' => 1, 'credited_amount' => $row['member_commission']]);
        if ($changed !== 1) return;
        (new CoreMemberAccountService())->addLog($row['site_id'], $row['member_id'], 'commission', $row['member_commission'], 'cps_rebate',
            '购物返利：' . mb_substr($row['title'] ?: $row['act_name'], 0, 40), $id);
    }

    private function reverse(int $id, array $row): void
    {
        $amount = (float)Db::name(self::TABLE)->where('id', $id)->value('credited_amount');
        $changed = Db::name(self::TABLE)->where(['id' => $id, 'credited' => 1])->update(['credited' => 2]);
        if ($changed !== 1 || $amount <= 0) return;
        // throws ACCOUNT_INSUFFICIENT if already withdrawn; the order is then kept as credited and logged for manual review
        (new CoreMemberAccountService())->addLog($row['site_id'], $row['member_id'], 'commission', -$amount, 'cps_rebate_refund',
            '订单失效，扣回返利：' . mb_substr($row['title'] ?: $row['act_name'], 0, 40), $id);
    }

    private function fetchJtk(int $from, int $to): array
    {
        $apikey = (string)env('JUTUIKE.APIKEY', '');
        if ($apikey === '') return [];
        $all = [];
        for ($page = 1; $page <= 50; $page++) {
            $res = (new Client(['timeout' => 15]))->get('https://api.jutuike.com/union/orders', ['query' => [
                'apikey' => $apikey, 'start_time' => date('Y-m-d H:i:s', $from), 'end_time' => date('Y-m-d H:i:s', $to),
                'query_type' => 2, 'page' => $page, 'pageSize' => 100,
            ]]);
            $body = json_decode((string)$res->getBody(), true);
            if (!is_array($body) || (int)($body['code'] ?? 0) !== 1) {
                $msg = (string)($body['msg'] ?? '');
                if (str_contains($msg, '无数据') || str_contains($msg, '暂无') || str_contains($msg, '没有')) return $all; // empty window, e.g. 【对应条件内无数据】
                throw new RuntimeException('jtk orders: ' . mb_substr($msg, 0, 60));
            }
            $data = $body['data'] ?? [];
            foreach ($data['data'] ?? [] as $o) $all[] = $o;
            if ($page >= (int)($data['last_page'] ?? 1)) break;
        }
        return $all;
    }

    private function fetchMeituan(int $from, int $to): array
    {
        if ((string)env('MEITUAN.APPKEY', '') === '') return [];
        $client = new MeituanClient();
        $all = [];
        foreach ([1, 2] as $platform) {
            $scrollId = '';
            for ($i = 0; $i < 100; $i++) {
                $params = ['platform' => $platform, 'queryTimeType' => 2, 'startTime' => $from, 'endTime' => $to, 'searchType' => 2, 'limit' => 100, 'page' => 1];
                if ($scrollId !== '') $params['scrollId'] = $scrollId;
                $data = $client->call('query_order', $params)['data'] ?? [];
                $list = $data['dataList'] ?? [];
                foreach ($list as $o) $all[] = $o;
                $next = (string)($data['scrollId'] ?? '');
                if (!$list || $next === '' || $next === $scrollId) break;
                $scrollId = $next;
            }
        }
        return $all;
    }
}
