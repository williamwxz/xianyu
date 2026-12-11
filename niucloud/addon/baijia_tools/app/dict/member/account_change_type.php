<?php
// Merged into niucloud's member account change types (core/dict/MemberAccountChangeType.php).
return [
    'commission' => [
        'cps_promotion' => ['name' => '一级推广奖励（平台佣金5%）', 'inc' => 1, 'dec' => 0],
        'cps_promotion_refund' => ['name' => '推广奖励扣回', 'inc' => 0, 'dec' => 1, 'is_change_get' => 0],
        'cps_promotion_l2' => ['name' => '二级推广奖励（平台佣金1%）', 'inc' => 1, 'dec' => 0],
        'cps_promotion_l2_refund' => ['name' => '二级推广奖励扣回', 'inc' => 0, 'dec' => 1, 'is_change_get' => 0],
        'cps_shop' => ['name' => '店铺奖励（剩余净收益20%）', 'inc' => 1, 'dec' => 0],
        'cps_shop_refund' => ['name' => '店铺奖励扣回', 'inc' => 0, 'dec' => 1, 'is_change_get' => 0],
        'cps_rebate' => ['name' => '购物返利', 'inc' => 1, 'dec' => 0],
        'cps_rebate_refund' => ['name' => '返利扣回（订单失效）', 'inc' => 0, 'dec' => 1, 'is_change_get' => 0],
    ],
    'growth' => [
        'baijia_dining_order' => ['name' => '在线点餐成长值', 'inc' => 1, 'dec' => 0],
        'baijia_movie_order' => ['name' => '电影票购票成长值', 'inc' => 1, 'dec' => 0],
    ],
    'point' => [
        'baijia_dining_point' => ['name' => '在线点餐赠送积分', 'inc' => 1, 'dec' => 0],
        'baijia_movie_point' => ['name' => '电影票购票赠送积分', 'inc' => 1, 'dec' => 0],
    ],
];
