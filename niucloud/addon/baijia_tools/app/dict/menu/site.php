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
]];
