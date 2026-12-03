<?php
namespace addon\baijia_tools\app\service\core;

use app\dict\cash_out\CashOutTypeDict;
use app\dict\member\MemberCashOutDict;
use app\dict\pay\PayDict;
use app\dict\pay\TransferDict;
use app\service\core\pay\CorePayEventService;
use app\service\core\pay\CoreTransferService;
use think\facade\Db;
use think\facade\Log;
use Yansongda\Pay\Pay;
use Yansongda\Pay\Plugin\Wechat\V3\Marketing\MchTransfer\QueryPlugin;

/**
 * Reconciles member cash-outs paid through WeChat 商家转账 when a callback is missed.
 * Core's own check only polls `dealing` and queries the retired batch-transfer API, so a bill
 * that waits for the member's confirmation never settles without the callback.
 * Results go through core transferNotify, so success completes the cash-out exactly once.
 */
class TransferReconcile
{
    public const STATES = [
        'ACCEPTED' => TransferDict::DEALING, 'PROCESSING' => TransferDict::DEALING,
        'WAIT_USER_CONFIRM' => TransferDict::WAIT_USER, 'TRANSFERING' => TransferDict::WAIT_USER_ING,
        'SUCCESS' => TransferDict::SUCCESS, 'FAIL' => TransferDict::FAIL,
        'CANCELING' => TransferDict::FAIL_ING, 'CANCELLED' => TransferDict::FAIL,
    ];
    private const OPEN = [TransferDict::DEALING, TransferDict::WAIT_USER, TransferDict::WAIT_USER_ING, TransferDict::FAIL_ING];
    private const BATCH = 50;

    /** @var callable(int, string): ?string upstream state, null when unknown */
    private $query;

    public function __construct(?callable $query = null)
    {
        $this->query = $query ?? fn(int $siteId, string $transferNo) => $this->wechatState($siteId, $transferNo);
    }

    public function run(?int $now = null): string
    {
        $now = $now ?? time();
        $done = ['checked' => 0, 'success' => 0, 'fail' => 0, 'released' => 0];
        $open = Db::name('pay_transfer')->where(['transfer_type' => TransferDict::WECHAT, 'trade_type' => CashOutTypeDict::MEMBER_CASH_OUT])
            ->whereIn('transfer_status', self::OPEN)->where('create_time', '<', $now - 60)
            ->order('id')->limit(self::BATCH)->column('site_id', 'transfer_no');
        foreach ($open as $transferNo => $siteId) {
            $status = $this->apply((int)$siteId, (string)$transferNo);
            if ($status === null) continue;
            $done['checked']++;
            if ($status === TransferDict::SUCCESS) $done['success']++;
            if ($status === TransferDict::FAIL) $done['fail']++;
        }
        // A failed bill cannot be paid again under the same out_bill_no. Return its cash-out to
        // 待转账 so the member can start a new transfer or cancel (which refunds the account).
        $stuck = Db::name('member_cash_out')->alias('c')
            ->join('pay_transfer t', 't.site_id = c.site_id AND t.transfer_no = c.transfer_no')
            ->where(['c.status' => MemberCashOutDict::TRANSFER_ING, 'c.transfer_type' => TransferDict::WECHAT, 't.transfer_status' => TransferDict::FAIL])
            ->order('c.id')->limit(self::BATCH)->field('c.id, c.site_id, c.transfer_no')->select()->toArray();
        foreach ($stuck as $cash) {
            if ($this->state((int)$cash['site_id'], (string)$cash['transfer_no']) !== TransferDict::FAIL) continue;
            $released = Db::name('member_cash_out')->where(['id' => $cash['id'], 'status' => MemberCashOutDict::TRANSFER_ING, 'transfer_no' => $cash['transfer_no']])
                ->update(['status' => MemberCashOutDict::WAIT_TRANSFER, 'transfer_no' => '', 'update_time' => $now]);
            $done['released'] += $released;
        }
        return json_encode($done);
    }

    /** Applies the upstream state to one open transfer; returns the applied status or null. */
    public function apply(int $siteId, string $transferNo): ?string
    {
        $status = $this->state($siteId, $transferNo);
        if ($status === null) return null;
        Db::startTrans();
        try {
            $local = Db::name('pay_transfer')->where(['site_id' => $siteId, 'transfer_no' => $transferNo])->lock(true)->value('transfer_status');
            if (!in_array($local, self::OPEN, true) || $local === $status) {
                Db::commit();
                return $local === $status ? $status : null;
            }
            (new CoreTransferService())->transferNotify($siteId, $transferNo, ['status' => $status, 'reason' => '微信转账' . ($status === TransferDict::FAIL ? '失败或已撤销' : '状态核对')]);
            Db::commit();
            return $status;
        } catch (\Throwable $e) {
            Db::rollback();
            Log::write('baijia transfer reconcile ' . $transferNo . ' failed: ' . $e->getMessage());
            return null;
        }
    }

    private function state(int $siteId, string $transferNo): ?string
    {
        $state = ($this->query)($siteId, $transferNo);
        return is_string($state) ? (self::STATES[$state] ?? null) : null;
    }

    /** Queries the current 商家转账 API by out_bill_no (= our transfer_no). */
    private function wechatState(int $siteId, string $transferNo): ?string
    {
        try {
            (new CorePayEventService())->init($siteId, 'transfer', PayDict::WECHATPAY)->app('transfer')->getLoader();
            $result = Pay::wechat()->pay(Pay::wechat()->mergeCommonPlugins([QueryPlugin::class]), ['out_bill_no' => $transferNo]);
            return isset($result['state']) ? (string)$result['state'] : null;
        } catch (\Throwable $e) {
            Log::write('baijia transfer query ' . $transferNo . ': ' . $e->getMessage());
            return null;
        }
    }
}
