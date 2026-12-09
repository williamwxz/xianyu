<?php
namespace addon\baijia_tools\app\service\core;

use app\dict\member\MemberAccountTypeDict;
use app\dict\pay\OnlinePayDict;
use app\dict\pay\PayDict;
use app\service\core\member\CoreMemberAccountService;
use app\service\core\pay\CorePayEventService;
use app\service\core\pay\CorePayService;
use core\exception\ApiException;
use Yansongda\Artful\Exception\InvalidResponseException;
use app\dict\pay\RefundDict;
use app\service\core\pay\CoreRefundService;
use think\facade\Db;
use think\facade\Log;

abstract class NativeOrderFulfillment
{
    protected const PENDING_LIMIT = PHP_INT_MAX;
    protected const GROWTH_TYPE = '';
    protected const GROWTH_LABEL = '';
    public function __construct(protected ?NativeTradeGateway $gateway = null, private ?CorePayEventService $wechat = null) {}

    public static function calcGrowthPoints(int $amountFen): int
    {
        return $amountFen > 0 ? max(1, (int)round($amountFen / 100)) : 0;
    }

    protected function creditGrowth(int $siteId, int $memberId, int $points, string $fromType, string $memo, int $orderId): bool
    {
        $exists = Db::name('member_account_log')
            ->where([
                'site_id' => $siteId,
                'member_id' => $memberId,
                'account_type' => MemberAccountTypeDict::GROWTH,
                'from_type' => $fromType,
                'related_id' => $orderId,
            ])
            ->find();
        if ($exists) return true;
        (new CoreMemberAccountService())->addLog($siteId, $memberId, MemberAccountTypeDict::GROWTH, $points, $fromType, $memo, $orderId);
        return true;
    }

    protected function awardOrderGrowth(array $row, array &$payload): int
    {
        $fromType = (string)static::GROWTH_TYPE;
        if ($fromType === '' || !empty($payload['growth_awarded_at'])) {
            return (int)($payload['growth_awarded'] ?? 0);
        }
        $points = max(0, (int)($payload['growth_points'] ?? self::calcGrowthPoints((int)($row['amount_fen'] ?? 0))));
        if ($points <= 0) return 0;
        $memo = (string)(static::GROWTH_LABEL ?: '订单完成成长值') . ' ' . (string)($row['sn'] ?? '');
        if ($this->creditGrowth((int)$row['site_id'], (int)$row['member_id'], $points, $fromType, trim($memo), (int)$row['id'])) {
            $payload['growth_awarded'] = $points;
            $payload['growth_awarded_at'] = time();
            Db::name(static::TABLE)->where('id', $row['id'])->update([
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            ]);
            return $points;
        }
        return 0;
    }

    protected function orderGateway(int $site, array $payload): NativeTradeGateway
    {
        return new (static::GATEWAY)($site);
    }

    protected function priceStillValid(NativeTradeGateway $gateway, array $row, array $params): bool
    {
        return true;
    }

    protected function refunds(): CoreRefundService
    {
        return new CoreRefundService();
    }

    protected function onOrderPaid(array $row, array $payload): void {}

    protected function onOrderIssued(array $row, array $payload, array $result): void {}

    public function run(): int
    {
        $site = (int)env('HAOJINGKE.SITE_ID',0);
        if (!$site) return 0;
        // Only a settled framework payment belonging to this order can start fulfillment.
        $orders = Db::name(static::TABLE)->alias('o')->join('pay p','p.site_id=o.site_id AND p.out_trade_no=BINARY o.out_trade_no AND p.trade_id=o.id AND p.from_main_id=o.member_id AND p.main_id=o.member_id')
            ->where(['o.site_id'=>$site,'p.trade_type'=>static::TRADE,'p.type'=>PayDict::WECHATPAY,'p.channel'=>'weapp','p.main_type'=>PayDict::MEMBER])
            ->whereRaw('ROUND(p.money * 100) = o.amount_fen')
            ->where(function ($query) {
                $query->where(function ($paid) {
                    $paid->where('p.status', PayDict::STATUS_FINISH)->whereIn('o.state',['paying','expired','pending','submitting','refund','issued']);
                })->whereOr(function ($unpaid) {
                    $unpaid->where('o.state','paying')->whereIn('p.status',[PayDict::STATUS_ING,PayDict::STATUS_CANCEL]);
                });
            })
            ->where('o.next_check','<=',time())->order('o.next_check,o.id')->limit(50)->field('o.*,p.status AS pay_status')->select()->toArray();
        foreach ($orders as $row) {
            try { $this->advance($row); }
            catch (\Throwable $e) { Log::warning(sprintf('Native order %s (%s) reconciliation failed: %s [%s]', $row['sn'], $row['state'], get_class($e), $e->getCode())); }
        }
        return count($orders);
    }

    private function reconcilePayment(array $row): string
    {
        if ((string)$row['pay_status'] === PayDict::STATUS_CANCEL) return 'expired';
        $site = (int)$row['site_id'];
        $number = $row['out_trade_no'];
        $wechat = $this->wechat ?? (new CorePayEventService())->init($site, 'weapp', PayDict::WECHATPAY);
        try {
            $receipt = $wechat->getOrder($number);
        } catch (InvalidResponseException $e) {
            $code = $e->response instanceof \Yansongda\Supports\Collection ? $e->response->get('code') : null;
            // A failed prepay may have created only the local payment record.
            if ($code !== 'ORDER_NOT_EXIST' || time() < $row['expires_at'] + 120) throw $e;
            $receipt = ['out_trade_no'=>$number, 'status'=>OnlinePayDict::CLOSED];
        }
        if (($receipt['out_trade_no'] ?? '') !== $number) return 'paying';
        $status = $receipt['status'];
        if ($status === OnlinePayDict::SUCCESS) {
            if ((int)$receipt['total_fen'] !== (int)$row['amount_fen'] || empty($receipt['trade_no'])) return 'review';
            (new CorePayService())->paySuccess($site, [
                'out_trade_no'=>$number, 'type'=>PayDict::WECHATPAY,
                'trade_no'=>$receipt['trade_no'], 'mch_id'=>$receipt['mch_id']
            ]);
            return 'paid';
        } elseif ($status === OnlinePayDict::CLOSED) {
            return Db::transaction(function () use ($site, $number) {
                $status = Db::name('pay')->where(['site_id'=>$site, 'out_trade_no'=>$number])->lock(true)->value('status');
                if ((string)$status === PayDict::STATUS_FINISH) return 'paying';
                if ((string)$status !== PayDict::STATUS_CANCEL && !(new CorePayService())->payClose($site, ['out_trade_no'=>$number])) return 'paying';
                return 'expired';
            });
        } elseif ($status === OnlinePayDict::NOTPAY && $row['expires_at'] <= time()) {
            // A payment can win the race with close. Wait for the next authoritative query.
            $wechat->close($number);
        }
        return 'paying';
    }

    private function advance(array $row): void
    {
        $table = fn() => Db::name(static::TABLE)->where('id',$row['id']);
        $lease = time()+120;
        if (!$table()->where(['state'=>$row['state'],'next_check'=>$row['next_check']])->update(['next_check'=>$lease])) return;
        $save = fn($values) => $table()->where('next_check',$lease)->update($values + ['next_check'=>time()+30]);
        if ((string)$row['pay_status'] !== PayDict::STATUS_FINISH) {
            $payment = $this->reconcilePayment($row);
            if ($payment !== 'paid') {
                $save(['state'=>$payment]);
                return;
            }
        }
        if ($row['state'] === 'expired') {
            $save(['state'=>'refund']);
            return;
        }
        if ($row['state'] === 'refund') {
            $refunds = $this->refunds();
            $no = $row['refund_no'];
            if (!$no) {
                $no = Db::transaction(function () use ($table,$lease,$row,$refunds) {
                    $locked = $table()->where('next_check',$lease)->lock(true)->find();
                    if (!$locked) return '';
                    $no = $refunds->create($row['site_id'],$row['out_trade_no'],$row['amount_fen']/100,static::REFUND_REASON,static::TRADE,$row['id']);
                    $table()->update(['refund_no'=>$no]);
                    return $no;
                });
            }
            if (!$no) return;
            $status = $refunds->findByRefundNo($row['site_id'],$no)->status;
            if ($status === RefundDict::WAIT) $refunds->refund($row['site_id'],$no);
            elseif ($status === RefundDict::DEALING) $refunds->check($row['site_id'],['out_trade_no'=>$row['out_trade_no'],'refund_no'=>$no]);
            $status = $refunds->findByRefundNo($row['site_id'],$no)->status;
            $state = match ($status) {
                RefundDict::WAIT, RefundDict::DEALING => 'refund',
                RefundDict::SUCCESS => 'refunded',
                default => 'review',
            };
            $save(['state'=>$state]);
            return;
        }
        $payload = json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
        $gateway = $this->gateway ?? $this->orderGateway((int)$row['site_id'],$payload);
        $params = $payload['params'];
        if ($row['state'] === 'issued') {
            $time = trim((string)($payload['show']['time'] ?? ''));
            $showAt = $time === '' ? false : strtotime($time . ' Asia/Shanghai');
            if (time() >= ($showAt === false ? (int)$row['expires_at'] : $showAt) + 86400) {
                $save(['next_check'=>4294967295]);
                return;
            }
        }
        if ($row['state'] === 'paying') {
            if ($row['expires_at'] <= time() || !$gateway::approved($row['sn']) || !$this->priceStillValid($gateway,$row,$params)) {
                $save(['state'=>'refund']);
                return;
            }
            // Commit the submission marker before the network call. After a timeout only query this serial.
            if (!$table()->where(['state'=>'paying','next_check'=>$lease])->update(['state'=>'submitting'])) return;
            $row['state'] = 'submitting';
            try { $this->onOrderPaid($row, $payload); }
            catch (\Throwable $e) { Log::warning(sprintf('Native order %s onOrderPaid hook failed: %s [%s]', $row['sn'], get_class($e), $e->getCode())); }
            // Even a successful create may only acknowledge receipt. The detail endpoint owns ticket state.
            $method = static::CREATE_METHOD;
        } else {
            $method = 'orderdetail';
        }
        try {
            if ($method === static::CREATE_METHOD) {
                $gateway->call($method, $params);
                $save(['state'=>'submitting']);
                return;
            }
            $data = $gateway->call($method, ['third_orderid'=>$row['sn']]);
        } catch (\Throwable $e) {
            // Gateway ApiException messages are sanitized; never log signed URLs or raw SDK responses.
            $reason = $e instanceof ApiException ? $e->getMessage() : get_class($e);
            Log::warning(sprintf('Native order %s %s failed [%s]: %s', $row['sn'], $method, $e->getCode(), $reason));
            $deadline = $row['state'] === 'pending' ? max((int)$row['expires_at'], (int)($payload['show']['until'] ?? 0)) : (int)$row['expires_at'];
            if ($row['state'] !== 'issued' && time() >= $deadline + 900) $save(['state'=>'review']);
            return;
        }
        $result = static::result($data,$params);
        if ($row['state'] === 'issued' && $result['state'] === 'review') {
            // Escalate post-issue changes (such as a partial restaurant refund) without erasing delivered credentials.
            unset($result['tickets']);
        } elseif ($row['state'] === 'issued' && $result['state'] !== 'refund') {
            // A replacement must carry at least the credentials already delivered in each format.
            $old = json_decode($row['tickets'],true) ?: [];
            $new = json_decode($result['tickets'] ?? 'null',true) ?: [];
            foreach (['ticketcode','ticketimage','realseat'] as $field) {
                if (count($new[$field] ?? []) < count($old[$field] ?? [])) {
                    $result = ['state'=>'issued'];
                    break;
                }
            }
        }
        if ($result['state'] === 'pending' && time() - (int)$row['expires_at'] > static::PENDING_LIMIT) $result = ['state'=>'review'];
        $prevState = (string)$row['state'];
        if (($result['state'] ?? '') === 'issued') $result['next_check'] = time()+600;
        $saved = $save($result);
        if ($saved && $prevState !== 'issued' && ($result['state'] ?? '') === 'issued') {
            try { $this->awardOrderGrowth($row, $payload); }
            catch (\Throwable $e) { Log::warning(sprintf('Native order %s growth award failed: %s [%s]', $row['sn'], get_class($e), $e->getCode())); }
            try { $this->onOrderIssued($row, $payload, $result); }
            catch (\Throwable $e) { Log::warning(sprintf('Native order %s onOrderIssued hook failed: %s [%s]', $row['sn'], get_class($e), $e->getCode())); }
        }
    }
}
