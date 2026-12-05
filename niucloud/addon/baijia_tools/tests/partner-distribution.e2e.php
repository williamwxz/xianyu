<?php
// Two-member end-to-end check of first-level distribution and partner shops, through the real
// HTTP entry (routes, middleware, login tokens) of a running niucloud. Repeatable: it resets its
// own fixtures, and refuses to run unless the database name ends with `_e2e`.
//
//   BAIJIA_E2E_BASE=http://bj-web:8080 php addon/baijia_tools/tests/partner-distribution.e2e.php
//
// Upstream boundaries are simulated, never called: 聚推客/美团 orders enter through the same
// normalizer + CpsOrderService::save the sync job uses; link conversion is checked by seeding
// the converted-link cache for the exact sid the server must compute; WeChat transfer states
// are injected into TransferReconcile. No real payment or transfer is made.
use addon\baijia_tools\app\service\core\CpsOrderNormalizer as N;
use addon\baijia_tools\app\service\core\CpsOrderService;
use addon\baijia_tools\app\service\core\PartnerShop;
use addon\baijia_tools\app\service\core\TransferReconcile;
use app\dict\cash_out\CashOutTypeDict;
use app\dict\member\MemberCashOutDict;
use app\dict\pay\TransferDict;
use app\service\core\pay\CoreTransferService;
use app\service\core\sys\CoreConfigService;
use think\facade\Cache;
use think\facade\Db;

chdir(getenv('NIUCLOUD_TEST_ROOT') ?: dirname(__DIR__, 3));
require 'vendor/autoload.php';
$app = new think\App();
$app->initialize();
$base = rtrim((string)getenv('BAIJIA_E2E_BASE'), '/');
$database = (string)config('database.connections.mysql.database');
if ($base === '' || !str_ends_with($database, '_e2e')) throw new RuntimeException('Set BAIJIA_E2E_BASE and use a *_e2e database');

$passed = 0;
function verify($condition, string $label): void
{
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    $passed++;
    echo "PASS $label\n";
}
function api(string $method, string $path, array $data = [], string $token = '', int $site = 100000, string $entry = 'api'): array
{
    global $base;
    $url = $base . '/' . $entry . '/' . $path . ($method === 'GET' && $data ? '?' . http_build_query($data) : '');
    $ch = curl_init($url);
    $headers = ['site-id: ' . $site, 'channel: weapp'];
    if ($token !== '') $headers[] = 'token: ' . $token;
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 20]);
    if ($method !== 'GET') {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $body = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode((string)$body, true);
    if (!is_array($json)) throw new RuntimeException("$method $path -> HTTP $status " . substr((string)$body, 0, 300));
    return $json;
}
function ok(array $res, string $label): mixed
{
    if ((int)($res['code'] ?? 0) !== 1) throw new RuntimeException("FAIL $label: " . json_encode($res, JSON_UNESCAPED_UNICODE));
    return $res['data'];
}
function register(string $name, int $pid = 0, int $site = 100000): array
{
    $captcha = ok(api('GET', 'captcha', [], '', $site), 'captcha');
    $code = Cache::get($captcha['captcha_key']);
    $data = ok(api('POST', 'register', ['username' => $name, 'password' => 'e2e-Pass-1', 'mobile' => '',
        'captcha_key' => $captcha['captcha_key'], 'captcha_code' => $code, 'pid' => $pid], '', $site), "register $name");
    $member = Db::name('member')->where(['site_id' => $site, 'username' => $name])->find();
    return ['token' => $data['token'], 'id' => (int)$member['member_id'], 'pid' => (int)$member['pid']];
}
function commission(int $member): float
{
    return (float)Db::name('member')->where('member_id', $member)->value('commission');
}
function ledger(int $member, string $type): array
{
    return Db::name('member_account_log')->where(['member_id' => $member, 'account_type' => 'commission', 'from_type' => $type])
        ->order('id')->column('account_data');
}
function meituan(string $sn, string $sid, int $status, string $profit, string $updated, string $refund = '0'): bool
{
    $row = N::meituan(['orderId' => $sn, 'sid' => $sid, 'status' => $status, 'profit' => $profit, 'refundProfit' => $refund, 'payPrice' => '200.00',
        'productName' => 'E2E ' . $sn, 'payTime' => '2026-12-04 12:00:00', 'updateTime' => $updated], (new CpsOrderService())->rate());
    return (new CpsOrderService())->save($row);
}
function upstream(string $sn, string $sid, int $status, string $fee, string $modified, string $pay = '100.00'): bool
{
    $row = N::jtk(['order_sn' => $sn, 'sid' => $sid, 'status' => $status, 'jtk_share_fee' => $fee, 'pay_price' => $pay,
        'order_title' => 'E2E ' . $sn, 'act_name' => '霸王餐', 'pay_time' => '2026-12-01 12:00:00', 'modified_time' => $modified],
        (new CpsOrderService())->rate());
    return (new CpsOrderService())->save($row);
}

// ---- reset fixtures ------------------------------------------------------------------------
$sites = [100000, 100001];
foreach (['member', 'member_account_log', 'member_cash_out', 'pay_transfer', 'baijia_cps_order', 'baijia_partner_shop'] as $table) Db::name($table)->where('site_id', 'in', $sites)->delete();
Db::name('baijia_cps_order')->where('order_sn', 'like', 'e2e-%')->delete();
Db::name('sys_config')->where('site_id', 'in', $sites)->delete();
Db::name('site')->where('site_id', 'in', $sites)->delete();
Db::name('site_group')->where('group_id', 900)->delete();
Db::name('addon')->where('key', 'baijia_tools')->delete();
Db::name('site_group')->insert(['group_id' => 900, 'group_name' => 'e2e', 'app' => '["baijia_tools"]', 'addon' => '[]', 'create_time' => time()]);
foreach ($sites as $site) {
    Db::name('site')->insert(['site_id' => $site, 'site_name' => $site === 100000 ? '的确省' : '其他站点', 'group_id' => 900, 'app_type' => 'site',
        'status' => 1, 'app' => '["baijia_tools"]', 'addons' => '[]', 'expire_time' => time() + 86400 * 365, 'create_time' => time()]);
    (new CoreConfigService())->setConfig($site, 'LOGIN', ['is_username' => 1, 'is_mobile' => 0, 'is_auth_register' => 1]);
}
Db::name('addon')->insert(['key' => 'baijia_tools', 'title' => '的确省', 'status' => 1, 'version' => '1.2.6', 'type' => 'app', 'install_time' => time()]);
(new CoreConfigService())->setConfig(100000, 'member_cash_out', ['is_open' => 1, 'transfer_type' => [TransferDict::WECHAT],
    'min' => '0.01', 'rate' => '0', 'is_auto_verify' => 1, 'is_auto_transfer' => 0]);
Cache::clear();

// ---- A invites B: binding happens only at first registration ---------------------------------
$tag = substr(md5((string)microtime(true)), 0, 6);
$a = register("e2ea$tag");
$b = register("e2eb$tag", $a['id']);
verify($b['pid'] === $a['id'], 'B registered through A\'s invite is bound to A');
$e = register("e2ee$tag");
verify(ok(api('GET', 'login', ['username' => "e2eb$tag", 'password' => 'e2e-Pass-1', 'pid' => $e['id']]), 'B login')['token'] !== ''
    && (int)Db::name('member')->where('member_id', $b['id'])->value('pid') === $a['id'], 'a later login with another invite keeps B bound to A');
$c = register("e2ec$tag", $a['id'], 100001);
verify($c['pid'] === 0, 'an inviter from another site is not bound');
$d = register("e2ed$tag", 99999999);
verify($d['pid'] === 0, 'an unknown inviter is not bound');

// ---- partner shops: admin binding is the only source -----------------------------------------
$shopE = PartnerShop::bind(100000, $e['id'], 'E 的小店', 1);
$shopA = PartnerShop::bind(100000, $a['id'], 'A 的小店', 1);
try { PartnerShop::bind(100000, $e['id'], '重复', 1); $dup = false; } catch (Throwable $ex) { $dup = true; }
verify($dup, 'a partner cannot be bound to a second shop');
$shopOther = PartnerShop::bind(100001, $c['id'], '他站小店', 1);
$admin = PartnerShop::page(100000, 1);
verify($admin['total'] === 2 && $admin['list'][0]['member_id'] == $a['id'] && $admin['list'][1]['nickname'] !== null, 'admin shop list shows this site\'s two shops with their partners');

// ---- link conversion writes the shop entry into the sid -------------------------------------
$link = function (string $sid) {
    Cache::set('baijia_jtk_link_bawangcan_' . $sid, ['name' => 'E2E ' . $sid, 'weapp' => null, 'h5' => ''], 600);
};
foreach (["s100000m{$b['id']}d$shopE", "s100000m{$b['id']}", "s100000gd$shopE"] as $sid) $link($sid);
$got = ok(api('GET', 'baijia_tools/jtk/link', ['key' => 'bawangcan', 'shop' => $shopE], $b['token']), 'link via shop E');
verify($got['name'] === "E2E s100000m{$b['id']}d$shopE", 'link from shop E records member B and shop E');
$got = ok(api('GET', 'baijia_tools/jtk/link', ['key' => 'bawangcan', 'shop' => $shopOther], $b['token']), 'link via other-site shop');
verify($got['name'] === "E2E s100000m{$b['id']}", 'a shop of another site is ignored');
$got = ok(api('GET', 'baijia_tools/jtk/link', ['key' => 'bawangcan', 'shop' => $shopE]), 'guest link via shop E');
verify($got['name'] === "E2E s100000gd$shopE", 'guest entry through a shop is attributed to the shop');

// ---- CPS orders: attribution, 5% on settlement, duplicates, reversal ------------------------
$sidShop = "s100000m{$b['id']}d$shopE";
$sidPlain = "s100000m{$b['id']}";
verify(upstream('e2e-1', $sidShop, 1, '10.00', '2026-12-01 12:00:00'), 'paid order via shop E saved');
$row = Db::name('baijia_cps_order')->where('order_sn', 'e2e-1')->find();
verify((int)$row['shop_id'] === $shopE && (int)$row['promoter_id'] === $a['id'] && (float)$row['promoter_commission'] === 0.5,
    'order belongs to shop E and its inviter commission (5% of 10.00) goes to A');
verify(commission($a['id']) === 0.0, 'nothing is credited before settlement');
upstream('e2e-1', $sidShop, 3, '10.00', '2026-12-02 08:00:00');
upstream('e2e-1', $sidShop, 3, '10.00', '2026-12-02 08:00:00'); // repeated notification
upstream('e2e-1', $sidShop, 1, '10.00', '2026-12-01 13:00:00'); // late, older event
verify(ledger($a['id'], 'cps_promotion') == ['0.50'] && commission($a['id']) === 0.5, 'A is credited 0.50 once despite repeats');
verify(ledger($b['id'], 'cps_rebate') == ['4.00'], 'B self rebate 10.00 × 0.8 × 0.5 = 4.00 credited once');
verify(ledger($e['id'], 'cps_shop') === [] && commission($e['id']) === 0.0
    && (int)Db::name('baijia_cps_order')->where('order_sn', 'e2e-1')->value('shop_hold') === CpsOrderService::HOLD_NET,
    'shop owner E is not credited while the channel net income is unconfirmed (待对账); A and B are paid anyway');
verify((int)Db::name('baijia_cps_order')->where('order_sn', 'e2e-1')->value('status') === N::SETTLED, 'older event does not reopen a settled order');

upstream('e2e-2', $sidPlain, 3, '3.37', '2026-12-02 09:00:00');
verify(Db::name('baijia_cps_order')->where('order_sn', 'e2e-2')->value('shop_id') == 0, 'fan order without a shop entry belongs to no shop');
verify(ledger($a['id'], 'cps_promotion') == ['0.50', '0.16'], '5% of 3.37 rounds down to 0.16');
upstream('e2e-2', $sidPlain, 4, '0', '2026-12-02 10:00:00');
upstream('e2e-2', $sidPlain, 4, '0', '2026-12-02 10:00:00');
verify(ledger($a['id'], 'cps_promotion_refund') == ['-0.16'] && abs(commission($a['id']) - 0.5) < 1e-9, 'invalid order reverses A\'s 0.16 once');
upstream('e2e-2', $sidPlain, 3, '3.37', '2026-12-02 11:00:00');
verify(ledger($a['id'], 'cps_promotion') == ['0.50', '0.16'], 'an invalidated order never earns again');

// shop entry is frozen on the order; a forged shop of another site is dropped
upstream('e2e-3', "s100000m{$b['id']}d$shopE", 1, '1.00', '2026-12-02 12:00:00');
upstream('e2e-3', "s100000m{$b['id']}d$shopA", 2, '1.00', '2026-12-02 13:00:00');
verify((int)Db::name('baijia_cps_order')->where('order_sn', 'e2e-3')->value('shop_id') === $shopE, 'the recorded shop of an order never moves');
upstream('e2e-4', "s100000m{$b['id']}d$shopOther", 1, '1.00', '2026-12-02 12:00:00');
verify((int)Db::name('baijia_cps_order')->where('order_sn', 'e2e-4')->value('shop_id') === 0, 'a shop of another site is not attributed');
// B later enters through A's shop: the new order belongs to A's shop
upstream('e2e-5', "s100000m{$b['id']}d$shopA", 1, '2.00', '2026-12-02 14:00:00');
for ($i = 0; $i < 21; $i++) upstream("e2e-p$i", "s100000gd$shopE", 2, '1.00', '2026-12-02 15:00:00', '9.90');

// ---- 合伙人管理 APIs: login, ownership, pagination, isolation ----------------------------------
verify((int)api('GET', 'baijia_tools/partner/orders')['code'] !== 1, 'shop orders require login');
$p1 = ok(api('GET', 'baijia_tools/partner/orders', ['page' => 1], $e['token']), 'E orders page 1');
$p2 = ok(api('GET', 'baijia_tools/partner/orders', ['page' => 2], $e['token']), 'E orders page 2');
$ids = array_merge(array_column($p1['list'], 'id'), array_column($p2['list'], 'id'));
verify($p1['total'] === 23 && count($p1['list']) === 20 && $p1['has_more'] && count($p2['list']) === 3 && !$p2['has_more']
    && count(array_unique($ids)) === 23, 'shop E lists its 23 orders over two pages without duplicates');
verify(!array_key_exists('member_id', $p1['list'][0]) && !array_key_exists('sid', $p1['list'][0]), 'shop orders expose no buyer identity');
$settled = ok(api('GET', 'baijia_tools/partner/orders', ['tab' => 'settled'], $e['token']), 'E settled');
verify($settled['total'] === 1 && $settled['list'][0]['status_name'] === '已结算', 'settled tab');
$aShop = ok(api('GET', 'baijia_tools/partner/orders', [], $a['token']), 'A shop orders');
verify($aShop['total'] === 1 && $aShop['list'][0]['title'] === 'E2E e2e-5', 'A\'s shop shows only orders entered through A\'s shop, not A\'s fans\' orders');
$income = ok(api('GET', 'baijia_tools/partner/income', [], $e['token']), 'E income');
verify($income['settled']['orders'] === 1 && $income['pending']['orders'] === 22 && $income['pending']['turnover'] === '307.90'
    && $income['revenue']['credited'] === '0.00' && $income['revenue']['reconcile_orders'] === 23 && $income['revenue']['rate'] === 0.2,
    'shop income reports settlement states; all 23 shop rewards wait for reconciliation');
verify($p1['list'][0]['reward']['state'] === 'reconcile' && $p1['list'][0]['reward']['text'] === '待对账', 'each shop order shows its reward as 待对账');
verify(ok(api('GET', 'baijia_tools/partner/shop', [], $b['token']), 'B shop')['shop'] === null, 'a member without a shop sees no shop');
verify((int)api('GET', 'baijia_tools/partner/orders', [], $e['token'], 100001)['code'] !== 1, 'a token is rejected on another site');
$cShop = ok(api('GET', 'baijia_tools/partner/orders', [], $c['token'], 100001), 'C shop on other site');
verify($cShop['total'] === 0, 'other site shop sees none of site 100000\'s orders');
PartnerShop::setStatus(100000, $shopE, PartnerShop::DISABLED);
$link("s100000m{$b['id']}");
$got = ok(api('GET', 'baijia_tools/jtk/link', ['key' => 'bawangcan', 'shop' => $shopE], $b['token']), 'link via disabled shop');
verify($got['name'] === "E2E s100000m{$b['id']}" && ok(api('GET', 'baijia_tools/partner/orders', [], $e['token']), 'E after disable')['total'] === 23,
    'a disabled shop gets no new entries and keeps its orders');

// ---- 推广中心: A's direct fans only ---------------------------------------------------------
$promo = ok(api('GET', 'baijia_tools/distribution/summary', [], $a['token']), 'A promotion summary');
verify($promo['fans'] === 1 && $promo['promotion_credited'] === '0.50', 'A has one fan and 0.50 credited');
verify(ok(api('GET', 'baijia_tools/distribution/summary', [], $e['token']), 'E promotion summary')['fans'] === 0, 'shop owner E has no fans from shop orders');
$fanOrders = ok(api('GET', 'baijia_tools/distribution/orders', [], $a['token']), 'A promotion orders');
verify($fanOrders['total'] === 5, 'A sees the 5 orders of fan B (guest shop orders excluded)');

// ---- WeChat withdrawal and reconciliation -----------------------------------------------------
$apply = api('POST', 'member/cash_out/apply', ['apply_money' => 0.5, 'account_type' => 'commission', 'transfer_type' => TransferDict::WECHAT], $a['token']);
$cash1 = (int)ok($apply, 'A applies to withdraw 0.50');
$member = Db::name('member')->where('member_id', $a['id'])->find();
verify((float)$member['commission'] === 0.0 && (float)$member['commission_cash_outing'] === 0.5
    && (int)Db::name('member_cash_out')->where('id', $cash1)->value('status') === MemberCashOutDict::WAIT_TRANSFER,
    'auto-approved withdrawal moves 0.50 into cash-outing');
verify(ok(api('GET', "member/cash_out/$cash1", [], $b['token']), 'B reads A cash out') === [], 'B cannot read A\'s withdrawal');
verify((int)api('PUT', "member/cash_out/cancel/$cash1", [], $b['token'])['code'] !== 1, 'B cannot cancel A\'s withdrawal');
$transfer = api('POST', "member/cash_out/transfer/$cash1", ['open_id' => 'e2e-openid'], $a['token']);
verify((int)$transfer['code'] !== 1 && (int)Db::name('member_cash_out')->where('id', $cash1)->value('status') === MemberCashOutDict::WAIT_TRANSFER,
    'without merchant transfer config the request fails and the withdrawal stays 待转账');

// Simulate WeChat accepting the bill (as CoreTransferService::transfer stores it), then reconcile.
$accept = function (int $cashId) {
    $cash = Db::name('member_cash_out')->where('id', $cashId)->find();
    $no = (new CoreTransferService())->create(100000, 'member', (int)$cash['member_id'], (float)$cash['money'], CashOutTypeDict::MEMBER_CASH_OUT, 'e2e');
    Db::name('pay_transfer')->where('transfer_no', $no)->update(['transfer_type' => TransferDict::WECHAT, 'transfer_status' => TransferDict::WAIT_USER, 'create_time' => time() - 600]);
    Db::name('member_cash_out')->where('id', $cashId)->update(['transfer_no' => $no, 'status' => MemberCashOutDict::TRANSFER_ING]);
    return $no;
};
$no1 = $accept($cash1);
$wechat = [$no1 => 'WAIT_USER_CONFIRM'];
$reconcile = new TransferReconcile(function (int $site, string $no) use (&$wechat) { return $wechat[$no] ?? null; });
$reconcile->run();
verify(Db::name('pay_transfer')->where('transfer_no', $no1)->value('transfer_status') === TransferDict::WAIT_USER
    && (int)Db::name('member_cash_out')->where('id', $cash1)->value('status') === MemberCashOutDict::TRANSFER_ING, 'unconfirmed bill stays open');
$wechat[$no1] = 'SUCCESS';
$reconcile->run();
$reconcile->run();
$member = Db::name('member')->where('member_id', $a['id'])->find();
verify((int)Db::name('member_cash_out')->where('id', $cash1)->value('status') === MemberCashOutDict::TRANSFERED
    && (float)$member['commission_cash_outing'] === 0.0,
    'WeChat SUCCESS found by reconciliation completes the withdrawal once');
try { (new CoreTransferService())->transferNotify(100000, $no1, ['status' => TransferDict::SUCCESS]); $again = true; } catch (Throwable $ex) { $again = false; }
verify(!$again && (float)Db::name('member')->where('member_id', $a['id'])->value('commission_cash_outing') === 0.0, 'a repeated success notification changes nothing');

// A failed or cancelled bill releases the withdrawal so the member can cancel and get it back.
upstream('e2e-6', $sidPlain, 3, '20.00', '2026-12-02 16:00:00');
verify(commission($a['id']) === 1.0, 'A earns 1.00 (5% of 20.00)');
$cash2 = (int)ok(api('POST', 'member/cash_out/apply', ['apply_money' => 1, 'account_type' => 'commission', 'transfer_type' => TransferDict::WECHAT], $a['token']), 'apply 1.00');
$no2 = $accept($cash2);
$wechat[$no2] = 'CANCELLED';
$reconcile->run();
$cash = Db::name('member_cash_out')->where('id', $cash2)->find();
verify(Db::name('pay_transfer')->where('transfer_no', $no2)->value('transfer_status') === TransferDict::FAIL
    && (int)$cash['status'] === MemberCashOutDict::WAIT_TRANSFER && $cash['transfer_no'] === '', 'a cancelled bill returns the withdrawal to 待转账');
ok(api('PUT', "member/cash_out/cancel/$cash2", [], $a['token']), 'A cancels the released withdrawal');
$member = Db::name('member')->where('member_id', $a['id'])->find();
verify((float)$member['commission'] === 1.0 && (float)$member['commission_cash_outing'] === 0.0, 'cancel returns 1.00 to A\'s commission');

// A reversal after A withdrew: the order is still invalidated, B's rebate is still reversed, and
// A's 1.00 stays recorded as outstanding (never a negative balance) until A has a balance again.
$cash3 = (int)ok(api('POST', 'member/cash_out/apply', ['apply_money' => 1, 'account_type' => 'commission', 'transfer_type' => TransferDict::WECHAT], $a['token']), 'apply 1.00 again');
$row6 = fn() => Db::name('baijia_cps_order')->where('order_sn', 'e2e-6')->find();
$bBefore = commission($b['id']);
verify(upstream('e2e-6', $sidPlain, 4, '0', '2026-12-02 17:00:00'), 'the invalidation is saved although A already withdrew');
$row = $row6();
verify((int)$row['status'] === N::INVALID && (int)$row['credited'] === 2 && (float)$row['credited_amount'] === 0.0
    && array_slice(ledger($b['id'], 'cps_rebate_refund'), -1) == ['-8.00'] && abs(commission($b['id']) - ($bBefore - 8)) < 1e-9,
    'the buyer B\'s 8.00 rebate is reversed independently');
verify((int)$row['promoter_credited'] === 2 && (float)$row['promoter_credited_amount'] === 1.0 && (int)$row['reversal_pending'] === 1
    && str_contains($row['reversal_note'], '一级 会员' . $a['id'] . ' 待扣回 1.00') && commission($a['id']) === 0.0 && ledger($a['id'], 'cps_promotion_refund') == ['-0.16'],
    'A\'s 1.00 is recorded as outstanding on the order; A\'s balance does not go negative');
upstream('e2e-6', $sidPlain, 4, '0', '2026-12-02 17:30:00');
upstream('e2e-6', $sidPlain, 3, '20.00', '2026-12-02 18:00:00');
verify((int)$row6()['status'] === N::INVALID && ledger($b['id'], 'cps_rebate_refund') == ['-1.34', '-8.00'] && count(ledger($b['id'], 'cps_rebate')) === 3
    && ledger($a['id'], 'cps_promotion_refund') == ['-0.16'] && (int)$row6()['reversal_pending'] === 1, 'repeated sync neither deducts B twice nor revives the order');
verify((new CpsOrderService())->retryReversals() === 0 && (int)$row6()['reversal_pending'] === 1, 'a retry without balance changes nothing');
verify(upstream('e2e-7', $sidPlain, 1, '2.00', '2026-12-02 19:00:00'), 'later orders keep saving');
ok(api('PUT', "member/cash_out/cancel/$cash3", [], $a['token']), 'A cancels the 1.00 withdrawal');
verify((new CpsOrderService())->retryReversals() === 1 && ledger($a['id'], 'cps_promotion_refund') == ['-0.16', '-1.00'] && commission($a['id']) === 0.0
    && (int)$row6()['reversal_pending'] === 0 && $row6()['reversal_note'] === '' && (float)$row6()['promoter_credited_amount'] === 0.0,
    'once A has a balance the retry deducts the outstanding 1.00');
verify((new CpsOrderService())->retryReversals() === 0 && ledger($a['id'], 'cps_promotion_refund') == ['-0.16', '-1.00'], 'retrying again deducts nothing more');

// ---- Two-level invites (5% + 1%): A invites B, B invites C, C invites D -------------------------
$a2 = register("e2el2a$tag");
$b2 = register("e2el2b$tag", $a2['id']);
$c2 = register("e2el2c$tag", $b2['id']);
$d2 = register("e2el2d$tag", $c2['id']);
$order = fn(string $sn) => Db::name('baijia_cps_order')->where('order_sn', $sn)->find();
$sidC = "s100000m{$c2['id']}";
$level2 = fn(int $member) => ledger($member, 'cps_promotion_l2');

upstream('e2e-l2-1', "s100000m{$c2['id']}d$shopA", 1, '10.00', '2026-12-03 10:00:00');
$row = $order('e2e-l2-1');
verify((int)$row['shop_id'] === $shopA && (int)$row['promoter_id'] === $b2['id'] && (int)$row['promoter2_id'] === $a2['id']
    && (float)$row['promoter2_rate'] === 0.01 && (float)$row['promoter_commission'] === 0.5 && (float)$row['promoter2_commission'] === 0.1,
    'C\'s order fixes B (5% = 0.50) and A (1% = 0.10) independently of the shop entry (shop A)');
verify(commission($a2['id']) === 0.0, 'no second-level credit before settlement');
upstream('e2e-l2-1', $sidC, 3, '10.00', '2026-12-03 11:00:00');
upstream('e2e-l2-1', $sidC, 3, '10.00', '2026-12-03 11:00:00');
verify($level2($a2['id']) == ['0.10'] && ledger($b2['id'], 'cps_promotion') == ['0.50'] && ledger($c2['id'], 'cps_rebate') == ['4.00'],
    'settlement pays B 0.50 and A an extra 0.10 (not taken from B) once despite a repeated notice');
upstream('e2e-l2-1', $sidC, 4, '0', '2026-12-03 12:00:00');
upstream('e2e-l2-1', $sidC, 4, '0', '2026-12-03 12:00:00');
verify(ledger($a2['id'], 'cps_promotion_l2_refund') == ['-0.10'] && ledger($b2['id'], 'cps_promotion_refund') == ['-0.50'] && commission($a2['id']) === 0.0,
    'invalidation reverses both levels once');
upstream('e2e-l2-1', $sidC, 3, '10.00', '2026-12-03 13:00:00');
verify($level2($a2['id']) == ['0.10'], 'a reversed order never pays the second level again');

upstream('e2e-l2-2', $sidC, 3, '20.00', '2026-12-03 14:00:00');
verify(array_slice(ledger($b2['id'], 'cps_promotion'), -1) == ['1.00'] && array_slice($level2($a2['id']), -1) == ['0.20'],
    '5% + 1% of 20.00: B 1.00 and A 0.20');

// Only two levels: D's order rewards C and B, never A.
upstream('e2e-l2-3', "s100000m{$d2['id']}", 3, '10.00', '2026-12-03 16:00:00');
$row = $order('e2e-l2-3');
verify((int)$row['promoter_id'] === $c2['id'] && (int)$row['promoter2_id'] === $b2['id'] && count($level2($a2['id'])) === 2
    && $level2($b2['id']) == ['0.10'], 'a third level up (A) earns nothing from D\'s order');

// Loops, self-invites, no upline and other-site inviters never pay.
Db::name('member')->where('member_id', $a2['id'])->update(['pid' => $b2['id']]);
upstream('e2e-l2-loop', "s100000m{$a2['id']}", 3, '10.00', '2026-12-03 17:00:00');
$row = $order('e2e-l2-loop');
verify((int)$row['promoter_id'] === $b2['id'] && (int)$row['promoter2_id'] === 0, 'a loop (A↔B) never pays the buyer as second level');
Db::name('member')->where('member_id', $a2['id'])->update(['pid' => $a2['id']]);
upstream('e2e-l2-self', "s100000m{$a2['id']}", 3, '10.00', '2026-12-03 17:00:00');
verify((int)$order('e2e-l2-self')['promoter_id'] === 0 && (int)$order('e2e-l2-self')['promoter2_id'] === 0, 'a self-invite earns nothing');
Db::name('member')->where('member_id', $a2['id'])->update(['pid' => 0]);
upstream('e2e-l2-top', "s100000m{$b2['id']}", 3, '10.00', '2026-12-03 17:00:00');
verify((int)$order('e2e-l2-top')['promoter_id'] === $a2['id'] && (int)$order('e2e-l2-top')['promoter2_id'] === 0
    && array_slice(ledger($a2['id'], 'cps_promotion'), -1) == ['0.50'], 'no upline above A: A gets only the direct 5%');
Db::name('member')->where('member_id', $b2['id'])->update(['pid' => $c['id']]); // a member id of site 100001
upstream('e2e-l2-site', $sidC, 3, '10.00', '2026-12-03 17:00:00');
verify((int)$order('e2e-l2-site')['promoter2_id'] === 0, 'an inviter on another site is never a second level');
upstream('e2e-l2-other', "s100001m{$c['id']}", 3, '10.00', '2026-12-03 17:00:00');
verify((int)$order('e2e-l2-other')['promoter_id'] === 0 && (int)$order('e2e-l2-other')['promoter2_id'] === 0, 'another site earns no referral');
Db::name('member')->where('member_id', $b2['id'])->update(['pid' => $a2['id']]);
verify((int)$order('e2e-l2-1')['promoter2_id'] === $a2['id'], 'later pid edits never move inviters on existing orders');

// 推广中心 shows each member's own level and amount.
$aOrders = ok(api('GET', 'baijia_tools/distribution/orders', [], $a2['token']), 'A2 promotion orders');
$levels = array_count_values(array_map(fn($r) => (int)$r['level'], $aOrders['list']));
verify($aOrders['total'] === 3 && ($levels[2] ?? 0) === 2 && ($levels[1] ?? 0) === 1, 'A sees 2 second-level orders and 1 direct order');
$l2 = array_values(array_filter($aOrders['list'], fn($r) => $r['title'] === 'E2E e2e-l2-2'))[0];
verify($l2['promoter_credited_amount'] === '0.20' && !isset($l2['promoter2_commission']), 'A sees only its own second-level amount');
$sum = ok(api('GET', 'baijia_tools/distribution/summary', [], $a2['token']), 'A2 summary');
verify($sum['level2_credited'] === '0.20' && $sum['level2_rate'] === 0.01 && $sum['fans'] === 1, 'A\'s summary: one direct fan, 0.20 second level credited (the reversed order excluded)');

// ---- Shop owner reward: 20% of the remaining positive net income ----------------------------
$s = register("e2es$tag");
$shopS = PartnerShop::bind(100000, $s['id'], 'S 的小店', 1);
$shopB2 = PartnerShop::bind(100000, $b2['id'], 'B2 的小店', 1);
$shopA2 = PartnerShop::bind(100000, $a2['id'], 'A2 的小店', 1);
$admin = (new app\service\admin\auth\LoginService())->createToken(app\model\sys\SysUser::find(1), 'admin')['token'];
$confirm = fn(string $source, string $sn, string $net, string $evidence = 'BILL-2026-12') =>
    api('POST', 'baijia_tools/partner/net', ['source' => $source, 'order_sn' => $sn, 'net_income' => $net, 'evidence' => $evidence], $admin, 100000, 'adminapi');
$sidCS = "s100000m{$c2['id']}d$shopS";

// Worked example (美团): commission 20.00; C rebate 10.00, B 5% 1.00, A 1% 0.20; evidenced net 18.00.
meituan('e2e-shop-1', $sidCS, 2, '20.00', '2026-12-04 12:00:00');
meituan('e2e-shop-1', $sidCS, 6, '20.00', '2026-12-04 13:00:00');
$row = $order('e2e-shop-1');
verify((int)$row['shop_owner_id'] === $s['id'] && (float)$row['shop_rate'] === 0.2 && (int)$row['shop_hold'] === CpsOrderService::HOLD_NET
    && ledger($s['id'], 'cps_shop') === [] && array_slice(ledger($c2['id'], 'cps_rebate'), -1) == ['10.00']
    && array_slice(ledger($b2['id'], 'cps_promotion'), -1) == ['1.00'] && array_slice($level2($a2['id']), -1) == ['0.20'],
    'without settlement evidence the shop reward waits (待对账) while rebate and both invite rewards are paid');
$sIncome = ok(api('GET', 'baijia_tools/partner/income', [], $s['token']), 'S income before evidence');
verify($sIncome['revenue']['reconcile_orders'] === 1 && $sIncome['revenue']['credited'] === '0.00', 'S sees one order 待对账');
$held = ok(api('GET', 'baijia_tools/partner/net', ['page' => 2], $admin, 100000, 'adminapi'), 'admin held list');
verify($held['total'] === 25 && array_column($held['list'], 'order_sn')[4] === 'e2e-shop-1' && $held['list'][4]['shop_name'] === 'S 的小店'
    && $held['list'][4]['member_commission'] === '10.00', 'admin sees all 25 waiting shop orders, oldest first, with the amounts already payable');
verify((int)$confirm('meituan', 'e2e-shop-1', '25.00')['code'] !== 1 && (int)$confirm('meituan', 'e2e-shop-1', '18.00', ' ')['code'] !== 1
    && (int)api('POST', 'baijia_tools/partner/net', ['source' => 'meituan', 'order_sn' => 'e2e-shop-1', 'net_income' => '18.00', 'evidence' => 'x'], $admin, 100001, 'adminapi')['code'] !== 1,
    'net above the commission, missing evidence, or another site is refused');
$res = ok($confirm('meituan', 'e2e-shop-1', '18.00', 'MT-BILL-20261204-001'), 'confirm net 18.00');
verify($res['shop_commission'] === '1.36' && (int)$res['shop_credited'] === 1 && ledger($s['id'], 'cps_shop') == ['1.36'],
    '(18.00 − 10.00 − 1.00 − 0.20) × 20% = 1.36 credited to S');
ok($confirm('meituan', 'e2e-shop-1', '18.00', 'MT-BILL-20261204-001'), 'confirm again');
meituan('e2e-shop-1', $sidCS, 6, '20.00', '2026-12-04 14:00:00');
verify(ledger($s['id'], 'cps_shop') == ['1.36'] && array_slice(ledger($b2['id'], 'cps_promotion'), -1) == ['1.00'], 'repeat confirmation and repeat sync pay nothing twice');
$id1 = (int)$order('e2e-shop-1')['id'];
echo "WORKED EXAMPLE e2e-shop-1 ledger (member, type, amount):\n";
foreach (Db::name('member_account_log')->where(['account_type' => 'commission', 'related_id' => $id1])->whereLike('from_type', 'cps_%')->order('id')->select() as $log) {
    $who = [$c2['id'] => 'C buyer', $b2['id'] => 'B direct', $a2['id'] => 'A second', $s['id'] => 'S shop'][(int)$log['member_id']] ?? $log['member_id'];
    echo "  $who {$log['from_type']} {$log['account_data']}\n";
}

// Partial refund then invalidation (美团 refundProfit): rewards follow the reduced commission.
meituan('e2e-shop-2', $sidCS, 6, '20.00', '2026-12-04 12:00:00');
ok($confirm('meituan', 'e2e-shop-2', '18.00'), 'confirm e2e-shop-2');
meituan('e2e-shop-2', $sidCS, 6, '20.00', '2026-12-04 15:00:00', '5.00');
$row = $order('e2e-shop-2');
verify((float)$row['commission'] === 15.0 && (int)$row['shop_hold'] === CpsOrderService::HOLD_NET && (float)$row['shop_credited_amount'] === 1.36
    && array_slice(ledger($b2['id'], 'cps_promotion_refund'), -1) == ['-0.25'] && array_slice(ledger($a2['id'], 'cps_promotion_l2_refund'), -1) == ['-0.05'],
    'a partial refund (20.00 → 15.00) lowers B by 0.25 and A by 0.05 and puts the shop reward back to 待对账');
ok($confirm('meituan', 'e2e-shop-2', '13.50'), 're-confirm e2e-shop-2');
verify(ledger($s['id'], 'cps_shop') == ['1.36', '1.36'] && ledger($s['id'], 'cps_shop_refund') == ['-0.84'],
    're-confirmed net 13.50: (13.50 − 10.00 − 0.75 − 0.15) × 20% = 0.52, so S is adjusted by −0.84');
meituan('e2e-shop-2', $sidCS, 4, '0', '2026-12-04 16:00:00');
meituan('e2e-shop-2', $sidCS, 6, '20.00', '2026-12-04 17:00:00');
$row = $order('e2e-shop-2');
verify(ledger($s['id'], 'cps_shop_refund') == ['-0.84', '-0.52'] && (int)$row['shop_credited'] === 2 && (int)$row['credited'] === 2
    && (int)$confirm('meituan', 'e2e-shop-2', '13.50')['code'] !== 1, 'invalidation reverses the shop reward once and the order never earns again');

// Stacking: the owner is also the direct (B) or second-level (A) inviter.
upstream('e2e-shop-3', "s100000m{$c2['id']}d$shopB2", 3, '10.00', '2026-12-04 12:00:00');
ok($confirm('jtk', 'e2e-shop-3', '9.00'), 'confirm e2e-shop-3');
verify(array_slice(ledger($b2['id'], 'cps_promotion'), -1) == ['0.50'] && ledger($b2['id'], 'cps_shop') == ['0.88'],
    'owner = direct inviter: B gets 5% 0.50 and the shop reward (9.00 − 4.00 − 0.50 − 0.10) × 20% = 0.88');
upstream('e2e-shop-4', "s100000m{$c2['id']}d$shopA2", 3, '10.00', '2026-12-04 12:00:00');
ok($confirm('jtk', 'e2e-shop-4', '9.00'), 'confirm e2e-shop-4');
verify(array_slice($level2($a2['id']), -1) == ['0.10'] && ledger($a2['id'], 'cps_shop') == ['0.88'], 'owner = second-level inviter: A gets 1% 0.10 and the shop reward 0.88');

// No buyer and no inviters: the whole net is the remainder. No shop and no upline: nothing extra.
upstream('e2e-shop-5', "s100000gd$shopS", 3, '5.00', '2026-12-04 12:00:00');
ok($confirm('jtk', 'e2e-shop-5', '4.00'), 'confirm e2e-shop-5');
verify(ledger($s['id'], 'cps_shop') == ['1.36', '1.36', '0.80'], 'guest order through S: 4.00 × 20% = 0.80');
upstream('e2e-shop-6', "s100000m{$a2['id']}", 3, '10.00', '2026-12-04 12:00:00');
$row = $order('e2e-shop-6');
verify((int)$row['shop_id'] === 0 && (int)$row['shop_owner_id'] === 0 && (int)$row['shop_hold'] === 0 && (int)$row['promoter_id'] === 0,
    'no shop and no upline: only the buyer rebate');

// Zero and negative remainder pay nothing.
meituan('e2e-shop-7', $sidCS, 6, '10.00', '2026-12-04 12:00:00');
$res = ok($confirm('meituan', 'e2e-shop-7', '5.60'), 'confirm zero');
verify($res['shop_commission'] === '0.00' && (int)$res['shop_credited'] === 1 && count(ledger($s['id'], 'cps_shop')) === 3,
    'net 5.60 − rebate 5.00 − 0.50 − 0.10 = 0: no shop reward, no ledger entry');
$res = ok($confirm('meituan', 'e2e-shop-7', '4.00'), 'confirm negative');
verify($res['shop_commission'] === '0.00' && count(ledger($s['id'], 'cps_shop')) === 3 && ledger($s['id'], 'cps_shop_refund') == ['-0.84', '-0.52'], 'a negative remainder pays nothing');

// The owner's own purchase keeps the normal rebate and earns no shop reward, so it needs no reconciliation.
upstream('e2e-shop-8', "s100000m{$s['id']}d$shopS", 3, '10.00', '2026-12-04 12:00:00');
$row = $order('e2e-shop-8');
verify(ledger($s['id'], 'cps_rebate') == ['4.00'] && (int)$row['shop_hold'] === CpsOrderService::HOLD_NONE && (float)$row['shop_commission'] === 0.0
    && (int)$row['shop_credited'] === 1 && (float)$row['shop_credited_amount'] === 0.0 && count(ledger($s['id'], 'cps_shop')) === 3,
    'self purchase: rebate 4.00 paid, no shop reward and not 待对账');
ok($confirm('jtk', 'e2e-shop-8', '9.00'), 'confirm self purchase anyway');
verify((float)$order('e2e-shop-8')['shop_commission'] === 0.0 && count(ledger($s['id'], 'cps_shop')) === 3, 'even with confirmed net income a self purchase pays no shop reward');

// An order attributed before release keeps its old terms: no second level, no shop reward.
upstream('e2e-shop-old', $sidCS, 1, '10.00', '2026-12-04 12:00:00');
Db::name('baijia_cps_order')->where('order_sn', 'e2e-shop-old')->update(['promoter2_rate' => 0, 'shop_owner_id' => 0, 'shop_rate' => 0, 'shop_hold' => 0]); // as post-deploy leaves existing rows
$a2Before = count($level2($a2['id']));
upstream('e2e-shop-old', $sidCS, 3, '10.00', '2026-12-04 13:00:00');
ok($confirm('jtk', 'e2e-shop-old', '9.00'), 'confirm old order');
$row = $order('e2e-shop-old');
verify(count($level2($a2['id'])) === $a2Before && (float)$row['promoter2_commission'] === 0.0 && (float)$row['shop_commission'] === 0.0
    && count(ledger($s['id'], 'cps_shop')) === 3, 'an order attributed before release is never back-paid a second level or a shop reward');

// Cross-shop views and ledger consistency with withdrawal.
$sOrders = ok(api('GET', 'baijia_tools/partner/orders', [], $s['token']), 'S orders');
$titles = array_column($sOrders['list'], 'title');
verify($sOrders['total'] === 6 && !in_array('E2E e2e-shop-3', $titles, true) && !in_array('E2E e2e-shop-4', $titles, true),
    'S lists only orders entered through S (not B\'s or A\'s shop)');
$byTitle = array_combine($titles, array_column($sOrders['list'], 'reward'));
verify($byTitle['E2E e2e-shop-1']['state'] === 'credited' && $byTitle['E2E e2e-shop-1']['amount'] === '1.36' && $byTitle['E2E e2e-shop-8']['state'] === 'self'
    && $byTitle['E2E e2e-shop-2']['state'] === 'reversed' && $byTitle['E2E e2e-shop-old']['state'] === 'none', 'each order shows its own shop reward state');
$bOrders = ok(api('GET', 'baijia_tools/partner/orders', [], $b2['token']), 'B2 shop orders');
verify($bOrders['total'] === 1 && $bOrders['list'][0]['reward']['amount'] === '0.88', 'B\'s shop shows only its own order and reward');
$sIncome = ok(api('GET', 'baijia_tools/partner/income', [], $s['token']), 'S income');
$shopLedger = array_sum(ledger($s['id'], 'cps_shop')) + array_sum(ledger($s['id'], 'cps_shop_refund'));
verify($sIncome['revenue']['credited'] === '2.16' && abs($shopLedger - 2.16) < 1e-9 && !isset($sIncome['revenue']['self_orders']) && $sIncome['revenue']['reconcile_orders'] === 0,
    'S income 2.16 equals the cps_shop ledger (1.36 + 1.36 − 0.84 − 0.52 + 0.80)');
verify(abs(commission($s['id']) - 6.16) < 1e-9, 'S balance = shop 2.16 + own rebate 4.00');
$cashS = (int)ok(api('POST', 'member/cash_out/apply', ['apply_money' => 6.16, 'account_type' => 'commission', 'transfer_type' => TransferDict::WECHAT], $s['token']), 'S withdraws 6.16');
$member = Db::name('member')->where('member_id', $s['id'])->find();
verify((float)$member['commission'] === 0.0 && (float)$member['commission_cash_outing'] === 6.16, 'S\'s shop reward is withdrawable like other commission');

// S has withdrawn everything: a lower correction, then an invalidation with four recipients.
$res = ok($confirm('meituan', 'e2e-shop-1', '10.00', 'MT-BILL-20261204-001-FIX'), 'downward correction after withdrawal');
verify($res['net_income'] === '10.00' && (int)$res['reversal_pending'] === 1 && $res['shop_credited_amount'] === '1.36'
    && commission($s['id']) === 0.0 && ledger($s['id'], 'cps_shop_refund') == ['-0.84', '-0.52'],
    'the corrected net is saved and S\'s 1.36 is recorded as outstanding; S\'s balance does not go negative');
$refunds = fn() => [count(ledger($c2['id'], 'cps_rebate_refund')), count(ledger($b2['id'], 'cps_promotion_refund')),
    count(ledger($a2['id'], 'cps_promotion_l2_refund')), count(ledger($s['id'], 'cps_shop_refund'))];
$before = $refunds();
meituan('e2e-shop-1', $sidCS, 4, '0', '2026-12-04 18:00:00');
meituan('e2e-shop-1', $sidCS, 4, '0', '2026-12-04 18:00:00');
meituan('e2e-shop-1', $sidCS, 6, '20.00', '2026-12-04 19:00:00');
$row = $order('e2e-shop-1');
verify((int)$row['status'] === N::INVALID && (int)$row['credited'] === 2 && (int)$row['promoter_credited'] === 2 && (int)$row['promoter2_credited'] === 2
    && (int)$row['shop_credited'] === 2 && (float)$row['shop_credited_amount'] === 1.36 && (int)$row['reversal_pending'] === 1
    && $refunds() == [$before[0] + 1, $before[1] + 1, $before[2] + 1, $before[3]]
    && array_slice(ledger($c2['id'], 'cps_rebate_refund'), -1) == ['-10.00'] && array_slice(ledger($b2['id'], 'cps_promotion_refund'), -1) == ['-1.00']
    && array_slice(ledger($a2['id'], 'cps_promotion_l2_refund'), -1) == ['-0.20'],
    'the invalidation is saved and C, B, A are each reversed once while S\'s 1.36 stays outstanding; repeats change nothing');
$owed = ok(api('GET', 'baijia_tools/partner/reversals', [], $admin, 100000, 'adminapi'), 'admin reversals');
$held = ok(api('GET', 'baijia_tools/partner/net', ['page' => 2], $admin, 100000, 'adminapi'), 'admin held page 2');
verify((int)$confirm('meituan', 'e2e-shop-1', '18.00')['code'] !== 1 && !in_array('e2e-shop-1', array_column($held['list'], 'order_sn'), true)
    && $owed['total'] === 1 && $owed['list'][0]['order_sn'] === 'e2e-shop-1' && str_contains($owed['list'][0]['reversal_note'], '店铺 会员' . $s['id'] . ' 待扣回 1.36'),
    'an invalidated order cannot be confirmed or paid again, leaves 待对账, and is listed as 待扣回');
verify(meituan('e2e-shop-9', $sidCS, 6, '10.00', '2026-12-04 20:00:00') && array_slice(ledger($c2['id'], 'cps_rebate'), -1) == ['5.00'], 'later orders keep settling');
verify((new CpsOrderService())->retryReversals() === 0 && count(ledger($s['id'], 'cps_shop_refund')) === 2, 'retry without balance changes nothing');
ok(api('PUT', "member/cash_out/cancel/$cashS", [], $s['token']), 'S cancels the withdrawal');
verify((new CpsOrderService())->retryReversals() === 1 && ledger($s['id'], 'cps_shop_refund') == ['-0.84', '-0.52', '-1.36']
    && (int)$order('e2e-shop-1')['reversal_pending'] === 0 && (float)$order('e2e-shop-1')['shop_credited_amount'] === 0.0 && abs(commission($s['id']) - 4.80) < 1e-9,
    'once S has a balance the retry deducts the outstanding 1.36 exactly once');
verify((new CpsOrderService())->retryReversals() === 0 && count(ledger($s['id'], 'cps_shop_refund')) === 3
    && ok(api('GET', 'baijia_tools/partner/reversals', [], $admin, 100000, 'adminapi'), 'admin reversals after')['total'] === 0, 'a second retry deducts nothing');
$sIncome = ok(api('GET', 'baijia_tools/partner/income', [], $s['token']), 'S income after recovery');
$shopLedger = array_sum(ledger($s['id'], 'cps_shop')) + array_sum(ledger($s['id'], 'cps_shop_refund'));
verify($sIncome['revenue']['credited'] === '0.80' && abs($shopLedger - 0.80) < 1e-9, 'S income 0.80 still equals the cps_shop ledger');

// Unpaid orders are neither 待对账 nor counted; status filters split the rest.
$heldTotal = fn() => ok(api('GET', 'baijia_tools/partner/net', [], $admin, 100000, 'adminapi'), 'held total')['total'];
$h0 = $heldTotal();
$r0 = ok(api('GET', 'baijia_tools/partner/income', [], $s['token']), 'S income')['revenue']['reconcile_orders'];
upstream('e2e-shop-unpaid', $sidCS, 0, '3.00', '2026-12-04 21:00:00');
verify($heldTotal() === $h0 && ok(api('GET', 'baijia_tools/partner/income', [], $s['token']), 'S income')['revenue']['reconcile_orders'] === $r0
    && ok(api('GET', 'baijia_tools/partner/orders', [], $s['token']), 'S all')['total'] === 7, 'an unpaid order is not listed, not 待对账 and not counted');
upstream('e2e-shop-paid', $sidCS, 1, '3.00', '2026-12-04 21:00:00');
$tab = fn(string $t) => ok(api('GET', 'baijia_tools/partner/orders', ['tab' => $t], $s['token']), "S tab $t")['total'];
verify($heldTotal() === $h0 + 1 && ok(api('GET', 'baijia_tools/partner/income', [], $s['token']), 'S income')['revenue']['reconcile_orders'] === $r0 + 1
    && $tab('') === 8 && $tab('pending') === 1 && $tab('settled') === 5 && $tab('invalid') === 2, 'once paid it is 待对账; filters: 1 pending, 5 settled, 2 invalid');

echo "$passed checks passed\n";
