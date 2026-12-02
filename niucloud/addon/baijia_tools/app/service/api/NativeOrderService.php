<?php
namespace addon\baijia_tools\app\service\api;

use app\dict\pay\PayDict;
use app\model\pay\Pay;
use app\service\core\pay\CorePayEventService;
use app\service\core\pay\CorePayService;
use core\exception\ApiException;
use think\facade\Db;

abstract class NativeOrderService extends MayiService
{
    abstract protected function view(array $row): array;
    abstract protected function verifyQuote(array $row): void;

    protected function mine()
    {
        return Db::name(static::TABLE)->where(['site_id'=>$this->site_id, 'member_id'=>$this->member_id]);
    }

    protected function saveQuote(array $row, string $key): array
    {
        return Db::transaction(function () use ($row, $key) {
            Db::name('member')->where(['site_id'=>$this->site_id,'member_id'=>$this->member_id])->lock(true)->find();
            $existing = $this->mine()->where('request_key', $key)->lock(true)->find();
            if ($existing) return $this->view($existing);
            Db::name(static::TABLE)->insert($row);
            return $this->detail($row['sn']);
        });
    }

    public function pay(string $sn): array
    {
        if (!(static::GATEWAY)::approved($sn)) throw new ApiException('本笔实付须经商户确认');
        $row = $this->mine()->where('sn',$sn)->find();
        if (!$row || !in_array($row['state'], ['quoted','paying'],true) || $row['expires_at'] <= time()) throw new ApiException('订单已更新，请重新确认');
        $member = Db::name('member')->where(['site_id'=>$this->site_id,'member_id'=>$this->member_id])->find();
        if ($this->channel !== 'weapp' || empty($member['weapp_openid'])) throw new ApiException('请在微信小程序内登录后支付');
        $this->verifyQuote($row);
        $money = $row['amount_fen'] / 100;
        $number = Db::transaction(function () use ($sn, $money) {
            $order = $this->mine()->where('sn',$sn)->lock(true)->find();
            if ($order['expires_at'] <= time() || !in_array($order['state'], ['quoted','paying'],true)) throw new ApiException('订单已更新');
            $number = $order['out_trade_no'];
            if (!$number) {
                $number = (new CorePayService())->create($this->site_id, PayDict::MEMBER, $this->member_id, $money, static::TRADE, $order['id'], static::DESCRIPTION);
                $this->mine()->where('sn',$sn)->update(['state'=>'paying','out_trade_no'=>$number]);
            }
            $pay = (new Pay())->where(['site_id'=>$this->site_id,'out_trade_no'=>$number])->lock(true)->find();
            if (!$pay || !in_array((string)$pay->status,[PayDict::STATUS_WAIT,PayDict::STATUS_ING],true)) throw new ApiException('支付状态已更新，请查看订单');
            $pay->save(['type'=>PayDict::WECHATPAY,'channel'=>'weapp','status'=>PayDict::STATUS_ING]);
            return $number;
        });
        return (new CorePayEventService())->init($this->site_id,'weapp',PayDict::WECHATPAY)->pay($number,$money,static::DESCRIPTION,'','','',$member['weapp_openid']);
    }

    public function detail(string $sn): array
    {
        $row = $this->mine()->where('sn',$sn)->find();
        if (!$row) throw new ApiException('订单不存在');
        return $this->view($row);
    }

    public function memberOrders(int $pageNumber): array
    {
        $rows = $this->mine()->order('id','desc')->page(max(1,$pageNumber),20)->select()->toArray();
        return ['list'=>array_map(fn($r) => $this->view($r),$rows),'has_more'=>count($rows) === 20];
    }
}
