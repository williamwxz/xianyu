<?php
// Merged into niucloud's 积分规则 (core/dict/PointRule.php). Read by NativeOrderFulfillment::pointsPerYuan;
// until an admin saves this rule, issued 点餐/电影 orders earn 1 point per paid yuan.
return [
    'grant' => [
        'baijia_order_consume' => [
            'key' => 'baijia_order_consume',
            'name' => '在线点餐/电影消费',
            'desc' => '在线点餐出取餐码、电影票出票后，按实付金额发放积分',
            'component' => '/src/addon/baijia_tools/views/member/point-rule-order.vue',
            'calculate' => '',
            'content' => [
                'admin' => function ($site_id, $config) {
                    return "在线点餐/电影每实付1元发放{$config['point']}积分";
                }
            ]
        ],
    ],
];
