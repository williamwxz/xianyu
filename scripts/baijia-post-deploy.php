<?php
// Idempotent post-deploy steps for baijia_tools on an already-installed site.
// Run as the PHP pool user: sudo -u www php baijia-post-deploy.php /www/wwwroot/niucloud
$root = $argv[1] ?? '';
if (!$root || !is_file($root . '/install.lock')) throw new RuntimeException('Expected installed niucloud root');
chdir($root);
require 'vendor/autoload.php';
(new think\App())->initialize();

use app\service\core\addon\CoreAddonInstallService;
use app\service\core\schedule\CoreScheduleInstallService;
use think\facade\Db;
use app\service\core\menu\CoreMenuService;

// CREATE TABLE IF NOT EXISTS — safe to repeat
CoreAddonInstallService::executeSql($root . '/addon/baijia_tools/sql/install.sql');
// registers schedule keys that do not exist yet
(new CoreScheduleInstallService())->installAddonSchedule('baijia_tools');
(new CoreMenuService())->refreshAddonMenu('baijia_tools');

$prefix = config('database.connections.mysql.prefix');
$table = $prefix . 'baijia_cps_order';
$existing = array_column(Db::query("SHOW COLUMNS FROM `{$table}`"), 'Field');
$changes = [];
foreach (['promoter_id' => 'int', 'promoter_commission' => 'decimal(10,2)', 'promoter_credited' => 'tinyint', 'promoter_credited_amount' => 'decimal(10,2)', 'shop_id' => 'int',
    'promoter2_id' => 'int', 'promoter2_rate' => 'decimal(6,4)', 'promoter2_commission' => 'decimal(10,2)',
    'promoter2_credited' => 'tinyint', 'promoter2_credited_amount' => 'decimal(10,2)',
    'shop_owner_id' => 'int', 'shop_rate' => 'decimal(6,4)', 'shop_commission' => 'decimal(10,2)', 'shop_credited' => 'tinyint',
    'shop_credited_amount' => 'decimal(10,2)', 'shop_hold' => 'tinyint', 'net_income' => 'decimal(10,2)', 'net_confirmed' => 'tinyint',
    'net_evidence' => "varchar(255) NOT NULL DEFAULT ''", 'net_confirmed_time' => 'int',
    'reversal_pending' => 'tinyint', 'reversal_note' => "varchar(255) NOT NULL DEFAULT ''"] as $column => $type) {
    // Existing rows get rate 0, so the reward rules never reach back to orders attributed before release.
    if (!in_array($column, $existing, true)) $changes[] = "ADD COLUMN `{$column}` " . (str_contains($type, 'DEFAULT') ? $type : "{$type} NOT NULL DEFAULT 0");
}
$indexes = array_column(Db::query("SHOW INDEX FROM `{$table}`"), 'Key_name');
if (!in_array('idx_promoter', $indexes, true)) $changes[] = 'ADD INDEX idx_promoter (site_id, promoter_id, status)';
if (!in_array('idx_shop', $indexes, true)) $changes[] = 'ADD INDEX idx_shop (site_id, shop_id, status)';
if (!in_array('idx_promoter2', $indexes, true)) $changes[] = 'ADD INDEX idx_promoter2 (site_id, promoter2_id, status)';
if (!in_array('idx_shop_owner', $indexes, true)) $changes[] = 'ADD INDEX idx_shop_owner (site_id, shop_owner_id, status)';
if (!in_array('idx_shop_hold', $indexes, true)) $changes[] = 'ADD INDEX idx_shop_hold (shop_hold, status)';
if (!in_array('idx_reversal', $indexes, true)) $changes[] = 'ADD INDEX idx_reversal (reversal_pending)';
if ($changes) Db::execute("ALTER TABLE `{$table}` " . implode(', ', $changes));
// Once, together with adding reversal_pending: the old code marked reversed rebates credited = 2
// but kept credited_amount. It now means "still paid", so zero it or a retry would deduct twice.
if (!in_array('reversal_pending', $existing, true)) Db::execute("UPDATE `{$table}` SET credited_amount = 0 WHERE credited = 2");

$shopTable = $prefix . 'baijia_partner_shop';
$shopExisting = array_column(Db::query("SHOW COLUMNS FROM `{$shopTable}`"), 'Field');
$shopChanges = [];
foreach ([
    'avatar' => 'varchar(255)',
    'intro' => 'varchar(255)',
    'region' => 'varchar(120)',
    'address' => 'varchar(255)',
    'wechat' => 'varchar(64)',
    'phone' => 'varchar(32)',
    'business_hours' => 'varchar(64)',
] as $column => $type) {
    if (!in_array($column, $shopExisting, true)) $shopChanges[] = "ADD COLUMN `{$column}` {$type} NOT NULL DEFAULT ''";
}
if ($shopChanges) Db::execute("ALTER TABLE `{$shopTable}` " . implode(', ', $shopChanges));

echo json_encode([
    'cps_table' => (bool)Db::query("SHOW TABLES LIKE '{$prefix}baijia_cps_order'"),
    'schedules' => Db::name('sys_schedule')->where('addon', 'baijia_tools')->column('status', 'key'),
], JSON_UNESCAPED_UNICODE), PHP_EOL;
