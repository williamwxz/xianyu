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

// Second level stays off unless a section below turns it on in this process only.
$app->env->set('DISTRIBUTION.LEVEL2_RATE', 0);
$app->env->set('DISTRIBUTION.LEVEL2_FROM_DIRECT', 0);
$passed = 0;
function verify($condition, string $label): void
{
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    $passed++;
    echo "PASS $label\n";
}
function api(string $method, string $path, array $data = [], string $token = '', int $site = 100000): array
{
    global $base;
    $url = $base . '/api/' . $path . ($method === 'GET' && $data ? '?' . http_build_query($data) : '');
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
verify(ledger($e['id'], 'cps_promotion') === [] && commission($e['id']) === 0.0, 'shop owner E is not credited while the shop rate is unconfirmed');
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
    && $income['revenue']['rule_confirmed'] === false && $income['revenue']['credited'] === '0.00', 'shop income reports settlement states and credits nothing');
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

// A reversal after the money was withdrawn needs manual handling and never goes negative.
$cash3 = (int)ok(api('POST', 'member/cash_out/apply', ['apply_money' => 1, 'account_type' => 'commission', 'transfer_type' => TransferDict::WECHAT], $a['token']), 'apply 1.00 again');
verify(!upstream('e2e-6', $sidPlain, 4, '0', '2026-12-02 17:00:00') && commission($a['id']) === 0.0
    && (int)Db::name('baijia_cps_order')->where('order_sn', 'e2e-6')->value('promoter_credited') === 1, 'reversal of withdrawn commission is held for manual reconciliation');

// ---- Two-level invites: A invites B, B invites C, C invites D ---------------------------------
$a2 = register("e2el2a$tag");
$b2 = register("e2el2b$tag", $a2['id']);
$c2 = register("e2el2c$tag", $b2['id']);
$d2 = register("e2el2d$tag", $c2['id']);
$order = fn(string $sn) => Db::name('baijia_cps_order')->where('order_sn', $sn)->find();
$sidC = "s100000m{$c2['id']}";
$level2 = fn(int $member) => ledger($member, 'cps_promotion_l2');

upstream('e2e-l2-old', $sidC, 1, '10.00', '2026-12-03 08:00:00');
$row = $order('e2e-l2-old');
verify((int)$row['promoter_id'] === $b2['id'] && (int)$row['promoter2_id'] === $a2['id'] && (float)$row['promoter2_rate'] === 0.0,
    'C\'s order fixes B as direct and A as second-level inviter');
$app->env->set('DISTRIBUTION.LEVEL2_RATE', '0.02');
upstream('e2e-l2-old', $sidC, 3, '10.00', '2026-12-03 09:00:00');
verify($level2($a2['id']) === [] && ledger($b2['id'], 'cps_promotion') == ['0.50'],
    'an order attributed before the second-level rate never pays A later; B keeps 5%');

// Rate applies to new orders only (provisional 2% for the check, on top of the 5%).
upstream('e2e-l2-1', "s100000m{$c2['id']}d$shopA", 1, '10.00', '2026-12-03 10:00:00');
$row = $order('e2e-l2-1');
verify((int)$row['shop_id'] === $shopA && (int)$row['promoter_id'] === $b2['id'] && (int)$row['promoter2_id'] === $a2['id']
    && (float)$row['promoter2_commission'] === 0.2, 'inviters are fixed independently of the shop entry (shop A)');
verify(commission($a2['id']) === 0.0, 'no second-level credit before settlement');
upstream('e2e-l2-1', $sidC, 3, '10.00', '2026-12-03 11:00:00');
upstream('e2e-l2-1', $sidC, 3, '10.00', '2026-12-03 11:00:00');
verify($level2($a2['id']) == ['0.20'] && ledger($b2['id'], 'cps_promotion') == ['0.50', '0.50'] && ledger($c2['id'], 'cps_rebate') == ['4.00', '4.00'],
    'settlement pays A 0.20 and B 0.50 once despite a repeated notice');
upstream('e2e-l2-1', $sidC, 4, '0', '2026-12-03 12:00:00');
upstream('e2e-l2-1', $sidC, 4, '0', '2026-12-03 12:00:00');
verify(ledger($a2['id'], 'cps_promotion_l2_refund') == ['-0.20'] && ledger($b2['id'], 'cps_promotion_refund') == ['-0.50'] && commission($a2['id']) === 0.0,
    'invalidation reverses both levels once');
upstream('e2e-l2-1', $sidC, 3, '10.00', '2026-12-03 13:00:00');
verify($level2($a2['id']) == ['0.20'], 'a reversed order never pays the second level again');

// Carved out of the 5%: B 0.30 + A 0.20; settings are snapshotted per order.
$app->env->set('DISTRIBUTION.LEVEL2_FROM_DIRECT', 1);
upstream('e2e-l2-2', $sidC, 1, '10.00', '2026-12-03 14:00:00');
$app->env->set('DISTRIBUTION.LEVEL2_RATE', 0);
$app->env->set('DISTRIBUTION.LEVEL2_FROM_DIRECT', 0);
upstream('e2e-l2-2', $sidC, 3, '10.00', '2026-12-03 15:00:00');
verify(array_slice(ledger($b2['id'], 'cps_promotion'), -1) == ['0.30'] && array_slice($level2($a2['id']), -1) == ['0.20'],
    'carved-out mode pays B 0.30 and A 0.20, priced by the settings at attribution');

// Only two levels: D's order rewards C and B, never A.
$app->env->set('DISTRIBUTION.LEVEL2_RATE', '0.02');
upstream('e2e-l2-3', "s100000m{$d2['id']}", 3, '10.00', '2026-12-03 16:00:00');
$row = $order('e2e-l2-3');
verify((int)$row['promoter_id'] === $c2['id'] && (int)$row['promoter2_id'] === $b2['id'] && count($level2($a2['id'])) === 2
    && $level2($b2['id']) == ['0.20'], 'a third level up (A) earns nothing from D\'s order');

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
verify((int)$order('e2e-l2-top')['promoter_id'] === $a2['id'] && (int)$order('e2e-l2-top')['promoter2_id'] === 0, 'no upline above A means no second level');
Db::name('member')->where('member_id', $b2['id'])->update(['pid' => $c['id']]); // a member id of site 100001
upstream('e2e-l2-site', $sidC, 3, '10.00', '2026-12-03 17:00:00');
verify((int)$order('e2e-l2-site')['promoter2_id'] === 0, 'an inviter on another site is never a second level');
upstream('e2e-l2-other', "s100001m{$c['id']}", 3, '10.00', '2026-12-03 17:00:00');
verify((int)$order('e2e-l2-other')['promoter_id'] === 0 && (int)$order('e2e-l2-other')['promoter2_id'] === 0, 'another site earns no referral');
Db::name('member')->where('member_id', $b2['id'])->update(['pid' => $a2['id']]);
verify((int)$order('e2e-l2-1')['promoter2_id'] === $a2['id'], 'later pid edits never move inviters on existing orders');

// 推广中心 shows each member's own level and amount; nothing appears while the rate was off.
$aOrders = ok(api('GET', 'baijia_tools/distribution/orders', [], $a2['token']), 'A2 promotion orders');
$levels = array_count_values(array_map(fn($r) => (int)$r['level'], $aOrders['list']));
verify($aOrders['total'] === 3 && ($levels[2] ?? 0) === 2 && ($levels[1] ?? 0) === 1, 'A sees 2 second-level orders with a rate and 1 direct order (the pre-rule order hidden)');
$l2 = array_values(array_filter($aOrders['list'], fn($r) => $r['title'] === 'E2E e2e-l2-2'))[0];
verify($l2['promoter_credited_amount'] === '0.20' && !isset($l2['promoter2_commission']), 'A sees only its own second-level amount');
$sum = ok(api('GET', 'baijia_tools/distribution/summary', [], $a2['token']), 'A2 summary');
verify($sum['level2_credited'] === '0.20' && $sum['fans'] === 1, 'A\'s summary: one direct fan, 0.20 second level credited (the reversed order excluded)');

echo "$passed checks passed\n";
