<?php
// Run with PHP CLI and an installed niucloud test database. All fixtures use connection-local temporary tables.
use addon\baijia_tools\app\service\core\CpsOrderService;
use addon\baijia_tools\app\service\core\MovieFulfillment;
use addon\baijia_tools\app\service\core\MovieGateway;
use app\service\core\pay\CorePayEventService;
use app\service\core\pay\CorePayService;
use think\facade\Db;
use think\facade\Event;
use addon\baijia_tools\app\service\core\KfcSupply;

$root = getenv('NIUCLOUD_TEST_ROOT') ?: dirname(__DIR__, 3);
chdir($root);
require 'vendor/autoload.php';
$app = new think\App();
$app->setRuntimePath(sys_get_temp_dir() . '/baijia-test-' . getmypid() . '/');
$app->initialize();
$prefix = config('database.connections.' . config('database.default'))['prefix'];
foreach (['baijia_movie_order', 'pay', 'baijia_cps_order', 'member', 'member_account_log','sys_config'] as $table) {
    $ddl = Db::query("SHOW CREATE TABLE `{$prefix}{$table}`")[0]['Create Table'];
    Db::execute(preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $ddl));
}
foreach (['PaySuccess','PayClose','MemberAccount'] as $event) Event::remove($event);
function verify($condition, string $label): void
{
    if (!$condition) throw new RuntimeException($label);
    echo "PASS $label\n";
}

$site = 100000;
$sn = 'fixture-issue';
$number = 'fixture-pay';
$app->env->set('HAOJINGKE.SITE_ID', $site);
$app->env->set('HAOJINGKE.MOVIE_APPROVED_ORDER', $sn);
$params = ['third_orderid'=>$sn,'uid'=>'fixture-member','showId'=>'fixture-show'];
$payload = ['params'=>$params,'show'=>['time'=>'invalid-date','until'=>time()+900]];
$order = fn() => Db::name('baijia_movie_order')->where('sn',$sn);
$pay = fn() => Db::name('pay')->where('out_trade_no',$number);
$id = Db::name('baijia_movie_order')->insertGetId(['site_id'=>$site,'member_id'=>7,'sn'=>$sn,'request_key'=>'fixture',
    'amount_fen'=>4250,'expires_at'=>time()+900,'state'=>'paying','payload'=>json_encode($payload),'out_trade_no'=>$number]);
Db::name('pay')->insert(['site_id'=>$site,'out_trade_no'=>$number,'trade_type'=>MovieFulfillment::TRADE,'trade_id'=>$id,'from_main_id'=>7,
    'main_id'=>7,'main_type'=>'member','status'=>1,'channel'=>'weapp','type'=>'wechatpay','money'=>'42.50','body'=>'fixture']);
$wechat = new class extends CorePayEventService {
    public string $status = 'NOTPAY';
    public int $closes = 0;
    public function getOrder(string $out_trade_no) {
        return ['out_trade_no'=>$out_trade_no,'trade_no'=>'fixture-wx','mch_id'=>'fixture-merchant','total_fen'=>4250,'status'=>$this->status];
    }
    public function close(string $out_trade_no) { ++$this->closes; }
};
$gateway = new class($site) extends MovieGateway {
    public int $creates = 0;
    public ?array $detail = null;
    public function call(string $method, array $params): array {
        if ($method === 'ordercreate') { ++$this->creates; return []; }
        if ($method !== 'orderdetail' || $this->detail === null) throw new RuntimeException('fixture missing upstream order');
        return $this->detail;
    }
};
$job = new MovieFulfillment($gateway,$wechat);
$tick = function () use ($job,$order) { $order()->update(['next_check'=>0]); verify($job->run() === 1,'scheduled order eligible'); };
$tick();
verify(!$gateway->creates && $order()->value('state') === 'paying','unpaid order stays payable');
$wechat->status = 'SUCCESS';
$events = 0;
Event::listen('PaySuccess',function () use (&$events) { ++$events; });
$tick();
verify((int)$pay()->value('status') === 2 && $pay()->value('trade_no') === 'fixture-wx','missed notification recovered');
(new CorePayService())->paySuccess($site,['out_trade_no'=>$number,'type'=>'wechatpay']);
verify($events === 1,'duplicate settlement emits one accounting event');
verify($gateway->creates === 1 && $order()->value('state') === 'submitting','minimal creation acknowledgement stays reconcilable');
$gateway->detail = ['third_orderid'=>$sn,'uid'=>$params['uid'],'orderid'=>'fixture-ticket','showid'=>$params['showId'],'status'=>4,'ticketcode'=>['000123']];
$tick();
$tickets = $order()->value('tickets');
verify(str_contains($tickets,'000123'),'pickup code delivered');
$gateway->detail['ticketcode'] = '';
$tick();
verify($order()->value('state') === 'issued' && $order()->value('tickets') === $tickets && $order()->value('next_check') < time()+86400,'incomplete detail and malformed showtime preserve issued ticket');
$gateway->detail['status'] = 10;
$tick();
verify($order()->value('state') === 'refund','confirmed closure sent to refund');
$order()->update(['state'=>'submitting','expires_at'=>time()-901]);
$gateway->detail = null;
$tick();
verify($order()->value('state') === 'review' && $gateway->creates === 1,'ambiguous submission reaches manual review without resubmission');
$pay()->update(['status'=>1]);
$order()->update(['state'=>'paying']);
$wechat->status = 'NOTPAY';
$tick();
verify($wechat->closes === 1 && $order()->value('state') === 'paying','expired prepay requests upstream closure');
$wechat->status = 'CLOSED';
$tick();
verify($order()->value('state') === 'expired' && (int)$pay()->value('status') === -1,'closed unpaid order expires permanently');

// Exercise the real SDK payload filter without sending a WeChat request.
$event = new CorePayEventService();
foreach (['site_id'=>$site,'type'=>'wechatpay','channel'=>'weapp','config'=>[]] as $field=>$value) {
    (new ReflectionProperty($event,$field))->setValue($event,$value);
}
$config = (new ReflectionProperty(core\pay\PayLoader::class,'config'))->getValue($event->app('refund'));
$wire = Yansongda\Artful\filter_params(new Yansongda\Supports\Collection(['notify_url'=>$config['notify_url'] ?? null]))->all();
verify(!isset($wire['notify_url']),'hostless CLI refund omits callback from request body');

Db::name('member')->insert(['member_id'=>7,'site_id'=>$site,'commission'=>0]);
$source = ['source'=>'jtk','order_sn'=>'withdrawn','site_id'=>$site,'member_id'=>7,'status'=>4,'upstream_update_time'=>1,
    'commission'=>1,'member_commission'=>1,'title'=>'fixture','act_name'=>'','sid'=>'s100000m7'];
Db::name('baijia_cps_order')->insert(['status'=>3,'credited'=>1,'credited_amount'=>1]+$source);
$cps = new CpsOrderService();
verify($cps->save($source),'invalidation of a withdrawn rebate is saved');
$withdrawn = Db::name('baijia_cps_order')->where('order_sn','withdrawn')->find();
verify((int)$withdrawn['status'] === 4 && (int)$withdrawn['credited'] === 2 && (float)$withdrawn['credited_amount'] === 1.0
    && (int)$withdrawn['reversal_pending'] === 1 && (float)Db::name('member')->where('member_id',7)->value('commission') === 0.0,
    'withdrawn rebate stays outstanding for retry without a negative balance');
verify($cps->save(['order_sn'=>'next','member_id'=>0,'status'=>1]+$source),'following order can advance');

$schema = preg_replace('/^CREATE (?:TEMPORARY )?TABLE/', 'CREATE TEMPORARY TABLE', Db::query("SHOW CREATE TABLE `{$prefix}baijia_movie_order`")[0]['Create Table']);
$schema = str_replace("{$prefix}baijia_movie_order","{$prefix}baijia_kfc_order",$schema);
Db::execute($schema);
$kfcGateway = new class($site) extends \addon\baijia_tools\app\service\core\KfcGateway {
    public int $submitted = 0;
    public int $status = 2;
    public string $code = '';
    public array $params = [];
    public array $extra = [];
    public string $total = '6.39';
    public bool $closed = false;
    public function call(string $method, array $params): array {
        if ($method === 'kfcordercheck' && $this->closed) throw new \core\exception\ApiException('门店已打烊');
        if ($method === 'kfcordercheck') return ['storeCode'=>'fixture-store','officialStatus'=>true,'name'=>'测试门店','address'=>'测试街',
            'totalAmount'=>$this->total,'goods'=>[['goodsId'=>'A1','goodsName'=>'拿铁','num'=>1]]];
        if ($method === 'orderpay') {
            ++$this->submitted;
            $this->params = $params;
            return [];
        }
        if ($method !== 'orderdetail' || $params !== ['third_orderid'=>$this->params['third_orderid']]) throw new RuntimeException('unexpected detail query');
        return $this->extra + $this->params + ['status'=>$this->status,'orderid'=>'fixture-kfc','takeCode'=>$this->code];
    }
};
// Site configuration and cache keys are isolated from real tenants.
$configSite = random_int(10000000, 99999999);
verify(KfcSupply::active($configSite) === 'mayi','existing site defaults to Mayi');
KfcSupply::select($configSite,'paused');
verify(KfcSupply::active($configSite+1) === 'mayi','source selection is site scoped');
try {
    KfcSupply::forNewOrder($configSite);
    throw new RuntimeException('paused site accepted a new order');
} catch (\core\exception\ApiException $e) {
    verify(str_contains($e->getMessage(),'暂停'),'paused source blocks checkout');
}
verify(KfcSupply::gateway($configSite,['source'=>'mayi']) instanceof \addon\baijia_tools\app\service\core\KfcGateway,'paid order keeps its gateway while new orders are paused');
verify(KfcSupply::gateway($configSite,[]) instanceof \addon\baijia_tools\app\service\core\KfcGateway,'legacy order keeps original gateway');
try {
    KfcSupply::select($configSite,'unconnected');
    throw new RuntimeException('unconnected source saved');
} catch (\core\exception\ApiException $e) {
    verify(KfcSupply::active($configSite)==='paused','invalid selection preserves previous setting');
}
KfcSupply::select($configSite,'mayi');
verify(KfcSupply::forNewOrder($configSite,'mayi')==='mayi','manual reactivation restores checkout');
$kfcSn = 'KFfixture';
$kfcNo = 'fixture-kfc-pay';
$kfcParams = ['third_orderid'=>$kfcSn,'storeId'=>'fixture-store','uid'=>'fixture-uid','pf'=>'kfc',
    'goods'=>'[{"linkId":"A1","quantity":1}]'];
$kfcOrder = fn()=>Db::name('baijia_kfc_order')->where('sn',$kfcSn);
$kfcId = Db::name('baijia_kfc_order')->insertGetId(['site_id'=>$site,'member_id'=>7,'sn'=>$kfcSn,'request_key'=>'fixture',
    'amount_fen'=>639,'expires_at'=>time()+600,'state'=>'paying','payload'=>json_encode(['params'=>$kfcParams]),'out_trade_no'=>$kfcNo]);
Db::name('pay')->insert(['site_id'=>$site,'out_trade_no'=>$kfcNo,'trade_type'=>'baijia_kfc','trade_id'=>$kfcId,'from_main_id'=>7,
    'main_id'=>7,'main_type'=>'member','status'=>2,'channel'=>'weapp','type'=>'wechatpay','money'=>'6.39','body'=>'fixture']);
$job = new class($kfcGateway,$wechat) extends \addon\baijia_tools\app\service\core\KfcFulfillment {
    public ?\app\service\core\pay\CoreRefundService $fakeRefunds = null;
    protected function refunds(): \app\service\core\pay\CoreRefundService { return $this->fakeRefunds ?? parent::refunds(); }
};
$kfcTick = function() use ($job,$kfcOrder) { $kfcOrder()->update(['next_check'=>0]); verify($job->run()===1,'KFC fixture selected'); };
$app->env->set('HAOJINGKE.KFC_APPROVED_ORDER','');
$kfcTick();
verify($kfcGateway->submitted===0 && $kfcOrder()->value('state')==='refund','unapproved KFC payment cannot submit');
$app->env->set('HAOJINGKE.KFC_APPROVED_ORDER',$kfcSn);
$kfcOrder()->update(['state'=>'paying']);
$kfcTick();
$kfcTick();
verify($kfcGateway->submitted===1 && $kfcOrder()->value('state')==='pending','single supplier submission, awaiting pickup');
$kfcGateway->code='0017';
$kfcGateway->status=3;
$kfcTick();
verify(json_decode($kfcOrder()->value('tickets'),true)['ticketcode']===['0017'],'leading zeros preserved in pickup code');
$kfcGateway->code='';
$kfcTick();
verify($kfcOrder()->value('state')==='issued','delayed detail cannot erase pickup');
$kfcGateway->code='0017';
$kfcGateway->extra=['returnprice'=>'2.00','returnCount'=>1];
$kfcTick();
verify($kfcOrder()->value('state')==='review','partial restaurant refund after pickup code escalates to review');
verify(json_decode($kfcOrder()->value('tickets'),true)['ticketcode']===['0017'],'review keeps the delivered pickup code');
$kfcGateway->extra=[];
$kfcOrder()->update(['state'=>'issued']);
$kfcGateway->status=5;
$kfcTick();
verify($kfcOrder()->value('state')==='refund','failed restaurant fulfillment enters original payment refund');

// Refund execution: one refund request per order, then the result decides the final state.
$refunds = new class extends \app\service\core\pay\CoreRefundService {
    public int $creates = 0;
    public int $sent = 0;
    public array $amounts = [];
    public string $status = \app\dict\pay\RefundDict::WAIT;
    public string $after = \app\dict\pay\RefundDict::SUCCESS;
    public function __construct() {}
    public function create(int $site_id, string $out_trade_no, float $money, string $reason = '', $trade_type = '', $trade_id = '') {
        ++$this->creates; $this->amounts[] = [$out_trade_no,$money]; return 'fixture-refund-'.$this->creates;
    }
    public function findByRefundNo(int $site_id, string $refund_no) { return (object)['status'=>$this->status]; }
    public function refund(int $site_id, string $refund_no, $voucher = '', $refund_type = '', $main_type = '', $main_id = 0) {
        ++$this->sent; $this->status = \app\dict\pay\RefundDict::DEALING; return true;
    }
    public function check($site_id, $data) { $this->status = $this->after; return true; }
};
$job->fakeRefunds = $refunds;
$kfcTick();
verify($refunds->creates===1 && $refunds->sent===1 && $refunds->amounts===[[$kfcNo,6.39]],'refund requested once for the full paid amount');
verify($kfcOrder()->value('refund_no')==='fixture-refund-1' && $kfcOrder()->value('state')==='refund','refund in progress keeps polling');
$kfcTick();
verify($refunds->creates===1 && $refunds->sent===1 && $kfcOrder()->value('state')==='refunded','confirmed refund completes without a second request');
$kfcOrder()->update(['state'=>'refund']);
$refunds->status = \app\dict\pay\RefundDict::FAIL;
$kfcTick();
verify($refunds->creates===1 && $kfcOrder()->value('state')==='review','failed refund goes to manual review');
$kfcOrder()->update(['state'=>'review','next_check'=>4294967295]);

// Price check right before submission to the supplier.
$paidKfc = function (string $sn) use ($site,$kfcParams) {
    $id = Db::name('baijia_kfc_order')->insertGetId(['site_id'=>$site,'member_id'=>7,'sn'=>$sn,'request_key'=>$sn,'amount_fen'=>639,
        'expires_at'=>time()+600,'state'=>'paying','payload'=>json_encode(['source'=>'mayi','summary'=>'拿铁×1',
        'params'=>['third_orderid'=>$sn,'storeName'=>'测试门店','storeAddress'=>'测试街']+$kfcParams]),'out_trade_no'=>$sn.'-pay']);
    Db::name('pay')->insert(['site_id'=>$site,'out_trade_no'=>$sn.'-pay','trade_type'=>'baijia_kfc','trade_id'=>$id,'from_main_id'=>7,
        'main_id'=>7,'main_type'=>'member','status'=>2,'channel'=>'weapp','type'=>'wechatpay','money'=>'6.39','body'=>'fixture']);
    return fn() => Db::name('baijia_kfc_order')->where('sn',$sn);
};
$priceSn = 'KFprice';
$priceOrder = $paidKfc($priceSn);
$app->env->set('HAOJINGKE.KFC_APPROVED_ORDER',$priceSn);
$submitted = $kfcGateway->submitted;
$kfcGateway->closed = true;
$priceOrder()->update(['next_check'=>0]);
$job->run();
verify($kfcGateway->submitted===$submitted && $priceOrder()->value('state')==='paying','closed store before submission neither submits nor refunds early');
$kfcGateway->closed = false;
$kfcGateway->total = '7.00';
$priceOrder()->update(['next_check'=>0]);
verify($job->run()===1,'KFC fixture selected');
verify($kfcGateway->submitted===$submitted && $priceOrder()->value('state')==='refund','price change after payment refunds instead of submitting');
$kfcGateway->total = '6.39';
$priceOrder()->update(['state'=>'review','next_check'=>4294967295]);

// Members and sites only see their own KFC orders.
$service = function (int $siteId, int $memberId) {
    $s = (new ReflectionClass(\addon\baijia_tools\app\service\api\KfcOrderService::class))->newInstanceWithoutConstructor();
    foreach (['site_id'=>$siteId,'member_id'=>$memberId] as $field=>$value) (new ReflectionProperty($s,$field))->setValue($s,$value);
    return $s;
};
$hidden = function ($s) use ($priceSn) {
    try { $s->detail($priceSn); return false; } catch (\core\exception\ApiException $e) { return $e->getMessage()==='订单不存在'; }
};
verify($service($site,7)->detail($priceSn)['id']===$priceSn,'owner can open the order');
verify($hidden($service($site,8)) && $service($site,8)->memberOrders(1)['list']===[],'another member cannot see the order');
verify($hidden($service($site+1,7)),'same member id on another site cannot see the order');

// Wildcard '*' approves all non-empty order SNs; empty value denies all.
$app->env->set('HAOJINGKE.KFC_APPROVED_ORDER', '');
verify(!\addon\baijia_tools\app\service\core\KfcGateway::approved('KFany123'), 'empty approval denies');
$app->env->set('HAOJINGKE.KFC_APPROVED_ORDER', '*');
verify(\addon\baijia_tools\app\service\core\KfcGateway::approved('KFany123'), 'wildcard approves any non-empty sn');
verify(!\addon\baijia_tools\app\service\core\KfcGateway::approved(''), 'wildcard still denies empty sn');
$app->env->set('HAOJINGKE.KFC_APPROVED_ORDER', '');

// Array and JSON-encoded takeCode payloads (e.g. Haojingke returns ["A0073"]).
$arrayRes = \addon\baijia_tools\app\service\core\KfcFulfillment::result(
    ['third_orderid'=>$kfcSn,'uid'=>'fixture-uid','storeId'=>'fixture-store','pf'=>'kfc','orderid'=>'332026120915310153316','status'=>3,'returnprice'=>'0.00','takeCode'=>['A0073',' ','A0073']],
    $kfcParams
);
verify($arrayRes['state']==='issued' && json_decode($arrayRes['tickets'],true)['ticketcode']===['A0073'],'array takeCode issues pickup code cleanly');
$jsonRes = \addon\baijia_tools\app\service\core\KfcFulfillment::result(
    ['third_orderid'=>$kfcSn,'uid'=>'fixture-uid','storeId'=>'fixture-store','pf'=>'kfc','orderid'=>'332026120915310153317','status'=>3,'takeCode'=>'["0017","0018"]'],
    $kfcParams
);
verify($jsonRes['state']==='issued' && json_decode($jsonRes['tickets'],true)['ticketcode']===['0017','0018'],'json array takeCode preserves multiple codes');
$emptyArrRes = \addon\baijia_tools\app\service\core\KfcFulfillment::result(
    ['third_orderid'=>$kfcSn,'uid'=>'fixture-uid','storeId'=>'fixture-store','pf'=>'kfc','orderid'=>'332026120915310153318','status'=>3,'takeCode'=>[]],
    $kfcParams
);
verify($emptyArrRes['state']==='pending' && $emptyArrRes['tickets']===null,'empty array takeCode stays pending');

// Store distance sorting: open stores closest-first, closed stores closest-first after open.
$sortedStores = \addon\baijia_tools\app\service\api\NativeCatalogService::sortStoresByDistance([
    ['id'=>'far','name'=>'Far','open'=>true,'lat'=>22.762594,'lng'=>114.405885],
    ['id'=>'closed-near','name'=>'Closed Near','open'=>false,'lat'=>22.5432,'lng'=>114.0580],
    ['id'=>'near','name'=>'Near','open'=>true,'lat'=>22.545623,'lng'=>114.059449],
    ['id'=>'no-coord','name'=>'No Coord','open'=>true,'lat'=>null,'lng'=>null],
], 22.5431, 114.0579);
verify(array_column($sortedStores,'id')===['near','far','no-coord','closed-near'],'stores sort by open status then ascending distance');
verify(str_ends_with($sortedStores[0]['distance'],'m') && str_ends_with($sortedStores[1]['distance'],'km'),'distance formatted in meters and kilometers');

// Growth points calculation: 1 yuan = 1 growth point, minimum 1 for positive orders.
verify(\addon\baijia_tools\app\service\core\NativeOrderFulfillment::calcGrowthPoints(1171) === 12, '11.71 yuan awards 12 growth');
verify(\addon\baijia_tools\app\service\core\NativeOrderFulfillment::calcGrowthPoints(40) === 1, '0.40 yuan awards minimum 1 growth');
verify(\addon\baijia_tools\app\service\core\NativeOrderFulfillment::calcGrowthPoints(0) === 0, '0 yuan awards 0 growth');

// GPS nearest city resolver without external map keys.
$mockAreas = [
    ['name'=>'上海市','shortname'=>'上海','latitude'=>'31.2304','longitude'=>'121.4737','level'=>1],
    ['name'=>'深圳市','shortname'=>'深圳','latitude'=>'22.5431','longitude'=>'114.0579','level'=>2],
];
$mockMeituan = [
    ['id'=>'SH_ID','name'=>'上海市','province'=>'上海市'],
    ['id'=>'SZ_ID','name'=>'深圳市','province'=>'广东省'],
];
$nearSz = \addon\baijia_tools\app\api\controller\Location::nearestCity(22.5456, 114.0594, $mockAreas, $mockMeituan);
verify(($nearSz['id'] ?? '') === 'SZ_ID', 'Shenzhen coords resolve to Shenzhen');
$nearOverseas = \addon\baijia_tools\app\api\controller\Location::nearestCity(37.7749, -122.4194, $mockAreas, $mockMeituan);
verify($nearOverseas === null, 'overseas coords > 500km return null');

// Dynamic home banner sanitization and sorting.
$cleanBanners = \addon\baijia_tools\app\service\core\HomeBannerService::sanitizeItems([
    ['id'=>'b2','image'=>'https://mini.baijia.life/static/b2.png','link_type'=>'service','target'=>'kfc','sort'=>20,'enabled'=>true],
    ['id'=>'b1','image'=>'/addon/baijia_tools/static/design/hero.png','link_type'=>'page','target'=>'/addon/baijia_tools/pages/movie/index','sort'=>10,'enabled'=>true],
]);
verify(array_column($cleanBanners,'id') === ['b1','b2'], 'banners sort ascending by sort');
$badBannerRejected = false;
try {
    \addon\baijia_tools\app\service\core\HomeBannerService::sanitizeItems([['image'=>'javascript:alert(1)']]);
} catch (\core\exception\ApiException $e) {
    $badBannerRejected = true;
}
verify($badBannerRejected, 'invalid banner image scheme is rejected');

// Growth + points on an issued order: credited once, and later checks of the issued order do not repeat it.
$benefits = new class extends MovieFulfillment {
    public function grant(array $row): array { $p = json_decode($row['payload'], true); $this->awardOrderBenefits($row, $p); return $p; }
};
Db::name('member')->where('member_id', 7)->update(['growth'=>0, 'growth_get'=>0, 'point'=>0, 'point_get'=>0]);
$benefitId = Db::name('baijia_movie_order')->insertGetId(['site_id'=>$site,'member_id'=>7,'sn'=>'fixture-benefit','request_key'=>'fixture-benefit',
    'amount_fen'=>3690,'expires_at'=>time()+900,'state'=>'issued','payload'=>json_encode(['growth_points'=>37]),'out_trade_no'=>'fixture-benefit-pay']);
$benefitRow = fn() => Db::name('baijia_movie_order')->where('id', $benefitId)->find();
$granted = $benefits->grant($benefitRow());
$member = Db::name('member')->where('member_id', 7)->find();
verify((int)$member["growth"] === 37 && (int)$member["point"] === 36 && $granted['point_awarded'] === 36,
    'issued 36.90 yuan order grants 37 growth and 36 points by default');
$benefits->grant($benefitRow());
Db::name('baijia_movie_order')->where('id', $benefitId)->update(['payload'=>json_encode(['growth_points'=>37])]);
$benefits->grant($benefitRow());
$member = Db::name('member')->where('member_id', 7)->find();
verify((int)$member['growth'] === 37 && (int)$member['point'] === 36
    && Db::name('member_account_log')->where(['related_id'=>$benefitId,'member_id'=>7])->whereIn('from_type',['baijia_movie_order','baijia_movie_point'])->count() === 2,
    'repeat checks and a lost payload flag do not credit twice');
(new \app\service\core\sys\CoreConfigService())->setConfig($site, 'POINT_RULE', ['grant'=>['baijia_order_consume'=>['is_use'=>0,'point'=>5]]]);
verify(MovieFulfillment::calcOrderPoints(3690, 2.5) === 92 && MovieFulfillment::calcOrderPoints(3690, 0.0) === 0,
    'points follow the configured per-yuan rate and 0 when the rule is off');

// Referrer binding: cycle detection + atomic once-only bind for unbound members.
$parents = [2 => 0, 7 => 2, 10 => 7, 15 => 10];
$lookupParent = static fn(int $id): int => $parents[$id] ?? 0;
verify(\addon\baijia_tools\app\service\core\ReferrerBinder::hasCycle(2, 2, $lookupParent) === true, 'self referral is a cycle');
verify(\addon\baijia_tools\app\service\core\ReferrerBinder::hasCycle(2, 7, $lookupParent) === true, 'binding ancestor under child is a cycle');
verify(\addon\baijia_tools\app\service\core\ReferrerBinder::hasCycle(2, 15, $lookupParent) === true, 'binding root under 3-hop descendant is a cycle');
verify(\addon\baijia_tools\app\service\core\ReferrerBinder::hasCycle(20, 15, $lookupParent) === false, 'binding fresh member under existing chain is valid');

if (!Db::name('member')->where('member_id', 8)->find()) {
    Db::name('member')->insert(['member_id'=>8,'site_id'=>$site,'commission'=>0,'pid'=>0]);
}
Db::name('member')->whereIn('member_id', [7, 8])->update(['pid' => 0]);
$selfRes = \addon\baijia_tools\app\service\core\ReferrerBinder::bindIfUnbound($site, 8, 8);
verify($selfRes['bound'] === false && $selfRes['reason'] === 'self', 'self bind is rejected');
$bindRes = \addon\baijia_tools\app\service\core\ReferrerBinder::bindIfUnbound($site, 8, 7);
verify($bindRes['bound'] === true && $bindRes['pid'] === 7, 'unbound member binds to valid same-site inviter');
$overwriteRes = \addon\baijia_tools\app\service\core\ReferrerBinder::bindIfUnbound($site, 8, 999);
verify($overwriteRes['bound'] === false && $overwriteRes['pid'] === 7 && $overwriteRes['reason'] === 'already_bound', 'existing referrer cannot be overwritten');
$cycleRes = \addon\baijia_tools\app\service\core\ReferrerBinder::bindIfUnbound($site, 7, 8);
verify($cycleRes['bound'] === false && $cycleRes['reason'] === 'cycle', 'reverse cycle bind is rejected');
if (!Db::name('member')->where('member_id', 8)->find()) {
    Db::name('member')->insert(['member_id'=>8,'site_id'=>$site,'commission'=>0,'pid'=>0]);
}
Db::name('member')->whereIn('member_id', [7, 8])->update(['pid' => 0]);

echo "PASS all reconciliation fixtures\n";
