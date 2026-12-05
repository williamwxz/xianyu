<?php
return [
    [
        'key' => 'baijia_movie_order_sync',
        'name' => '影票出票及退款核对',
        'desc' => '核对微信实付、出票与取票码',
        'time' => ['type' => 'min', 'min' => 1],
        'class' => 'addon\baijia_tools\app\job\MovieOrderSync',
        'function' => ''
    ],
    [
        'key' => 'baijia_kfc_order_sync',
        'name' => '肯德基出餐及退款核对',
        'desc' => '核对微信实付、出餐与取餐码',
        'time' => ['type' => 'min', 'min' => 1],
        'class' => 'addon\baijia_tools\app\job\KfcOrderSync',
        'function' => ''
    ],
    [
        'key' => 'baijia_cps_order_sync',
        'name' => '同步聚推客/美团订单并结算返利',
        'desc' => '每 10 分钟按更新时间拉取订单；已结算订单给会员记返利',
        'time' => ['type' => 'min', 'min' => 10],
        'class' => 'addon\baijia_tools\app\job\CpsOrderSync',
        'function' => ''
    ],
    [
        'key' => 'baijia_transfer_reconcile',
        'name' => '核对会员微信提现',
        'desc' => '按商家转账单号查询微信状态；成功完成提现，失败后退回待转账以便重新收款或取消',
        'time' => ['type' => 'min', 'min' => 5],
        'class' => 'addon\baijia_tools\app\job\TransferReconcileJob',
        'function' => ''
    ],
];
