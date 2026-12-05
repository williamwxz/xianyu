<?php
return [[
    'menu_name'=>'肯德基点餐货源','menu_key'=>'baijia_kfc_supply','menu_short_name'=>'点餐货源',
    'parent_key'=>'setting_tool','menu_type'=>'1','icon'=>'','api_url'=>'baijia_tools/kfc/supply',
    'router_path'=>'baijia_tools/kfc/supply','view_path'=>'dining/supply','methods'=>'get','sort'=>0,'status'=>1,'is_show'=>1,
    'children'=>[[
        'menu_name'=>'切换点餐货源','menu_key'=>'baijia_kfc_supply_edit','menu_short_name'=>'切换货源',
        'menu_type'=>'2','icon'=>'','api_url'=>'baijia_tools/kfc/supply','router_path'=>'','view_path'=>'',
        'methods'=>'put','sort'=>0,'status'=>1,'is_show'=>0,
    ]],
], [
    'menu_name'=>'合伙人店铺','menu_key'=>'baijia_partner_shop','menu_short_name'=>'合伙人店铺',
    'parent_key'=>'setting_tool','menu_type'=>'1','icon'=>'','api_url'=>'baijia_tools/partner/shops',
    'router_path'=>'baijia_tools/partner/shops','view_path'=>'partner/shops','methods'=>'get','sort'=>0,'status'=>1,'is_show'=>1,
    'children'=>[[
        'menu_name'=>'绑定合伙人店铺','menu_key'=>'baijia_partner_shop_bind','menu_short_name'=>'绑定店铺',
        'menu_type'=>'2','icon'=>'','api_url'=>'baijia_tools/partner/shops','router_path'=>'','view_path'=>'',
        'methods'=>'post','sort'=>0,'status'=>1,'is_show'=>0,
    ], [
        'menu_name'=>'停用或启用合伙人店铺','menu_key'=>'baijia_partner_shop_status','menu_short_name'=>'店铺状态',
        'menu_type'=>'2','icon'=>'','api_url'=>'baijia_tools/partner/shops/<id>/status','router_path'=>'','view_path'=>'',
        'methods'=>'put','sort'=>0,'status'=>1,'is_show'=>0,
    ], [
        'menu_name'=>'查看待对账店铺订单','menu_key'=>'baijia_partner_net_list','menu_short_name'=>'待对账订单',
        'menu_type'=>'2','icon'=>'','api_url'=>'baijia_tools/partner/net','router_path'=>'','view_path'=>'',
        'methods'=>'get','sort'=>0,'status'=>1,'is_show'=>0,
    ], [
        'menu_name'=>'确认订单结算净收入','menu_key'=>'baijia_partner_net_confirm','menu_short_name'=>'确认净收入',
        'menu_type'=>'2','icon'=>'','api_url'=>'baijia_tools/partner/net','router_path'=>'','view_path'=>'',
        'methods'=>'post','sort'=>0,'status'=>1,'is_show'=>0,
    ], [
        'menu_name'=>'查看待扣回订单','menu_key'=>'baijia_partner_reversals','menu_short_name'=>'待扣回订单',
        'menu_type'=>'2','icon'=>'','api_url'=>'baijia_tools/partner/reversals','router_path'=>'','view_path'=>'',
        'methods'=>'get','sort'=>0,'status'=>1,'is_show'=>0,
    ]],
]];
