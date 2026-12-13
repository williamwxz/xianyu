<?php
// Run standalone with pdo_sqlite. Use the real ThinkORM query builder against isolated tables.
namespace core\base {
    class BaseApiService { protected $site_id = 1, $member_id = 2; }
}
namespace think\facade {
    class Db {
        public static $manager;
        public static function name($name) { return self::$manager->name($name); }
    }
}
namespace addon\baijia_tools\app\service\api {
    function env($key, $default) { return $default; }
}
namespace {
    use addon\baijia_tools\app\service\api\CpsOrderApiService;
    use addon\baijia_tools\app\service\core\NativeSavings;
    use think\facade\Db;

    require __DIR__.'/../../../vendor/autoload.php';
    require __DIR__.'/../app/service/core/NativeSavings.php';
    require __DIR__.'/../app/service/api/CpsOrderApiService.php';

    function check($actual, $expected) {
        if ($actual !== $expected) throw new RuntimeException(var_export([$actual, $expected], true));
    }

    check(NativeSavings::fen(['saved_fen'=>123,'orig_fen'=>2000], 1000), 123);
    check(NativeSavings::fen(['saved_fen'=>0,'orig_fen'=>1501], 1000), 501);
    check(NativeSavings::fen(['discount_fen'=>45,'supplier_fen'=>1045], 1000), 45);
    check(NativeSavings::fen(['supplier_fen'=>1088], 1000), 88);
    check(NativeSavings::fen(['orig_fen'=>999], 1000), 0);
    check(NativeSavings::fen(['saved_fen'=>0], 1000), 0);
    check(NativeSavings::fen(['growth_awarded'=>43,'point_awarded'=>101], 4300), null);

    $db = Db::$manager = new think\DbManager();
    $db->setConfig(['default'=>'test','connections'=>['test'=>['type'=>'sqlite','database'=>':memory:']]]);
    $db->execute('CREATE TABLE baijia_cps_order (site_id INTEGER, member_id INTEGER, status INTEGER, credited INTEGER, credited_amount REAL, member_commission REAL)');
    $db->execute('INSERT INTO baijia_cps_order VALUES (1,2,3,1,1.25,1.25),(1,2,2,0,0,0.52),(1,2,4,2,0,100),(2,2,1,0,0,100)');
    foreach (['baijia_kfc_order','baijia_movie_order'] as $table) {
        $db->execute("CREATE TABLE $table (site_id INTEGER, member_id INTEGER, state TEXT, amount_fen INTEGER, payload TEXT)");
    }
    $api = new CpsOrderApiService();
    check($api->summary()['total_saved'], 1.77);
    $insert = function ($state, $payload, $member = 2, $site = 1, $table = 'baijia_kfc_order') {
        Db::name($table)->insert(['site_id'=>$site,'member_id'=>$member,'state'=>$state,'amount_fen'=>1000,
            'payload'=>is_array($payload) ? json_encode($payload) : $payload]);
    };
    foreach (['quoted','paying','refund','refunded','review','expired'] as $state) $insert($state, ['saved_fen'=>999]);
    $insert('issued', ['saved_fen'=>999], 3);
    $insert('issued', ['saved_fen'=>999], 2, 2);
    $insert('issued', ['saved_fen'=>120,'growth_awarded'=>10]);
    $insert('pending', ['orig_fen'=>1101]);
    $insert('submitting', ['discount_fen'=>45]);
    $insert('issued', ['show'=>['market_fen'=>600],'params'=>['seatId'=>'a|b']], 2, 1, 'baijia_movie_order');
    $insert('issued', ['params'=>['goods'=>'[]'],'summary'=>'old']);
    $insert('issued', 'broken');
    $summary = $api->summary();
    check($summary['native_order_count'], 6);
    check($summary['unpriced_order_count'], 2);
    check($summary['native_saved'], 4.66);
    check($summary['total_saved'], 6.43);
    check($summary['order_count'], 8);
    echo "Native savings and summary OK\n";
}
