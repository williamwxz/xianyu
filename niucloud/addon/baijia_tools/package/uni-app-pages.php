<?php
return ['pages' => <<<'PAGES'
// PAGE_BEGIN
{
    "root": "addon/baijia_tools",
    "pages": [
        {
            "path": "pages/home/index",
            "style": {
                "navigationStyle": "custom",
                "navigationBarTitleText": "的确省"
            }
        },
        {
            "path": "pages/map/index",
            "style": {
                "navigationStyle": "custom",
                "navigationBarTitleText": "生活街区",
                "disableScroll": true,
                "backgroundColor": "#fff9f1"
            }
        },
        {
            "path": "pages/mine/index",
            "style": {
                "navigationStyle": "custom",
                "navigationBarTitleText": "我的"
            }
        },
        {
            "path": "pages/mine/tasks",
            "style": {
                "navigationStyle": "custom",
                "navigationBarTitleText": "任务中心"
            }
        },
        {
            "path": "pages/service/index",
            "style": {
                "navigationBarTitleText": "服务"
            }
        },
        {
            "path": "pages/promotion/index",
            "style": { "navigationStyle": "custom", "navigationBarTitleText": "收益明细" }
        },
        {
            "path": "pages/promotion/team",
            "style": { "navigationStyle": "custom", "navigationBarTitleText": "我的团队" }
        },
        {
            "path": "pages/promotion/orders",
            "style": { "navigationStyle": "custom", "navigationBarTitleText": "分销单位" }
        },
        {
            "path": "pages/promotion/invite",
            "style": { "navigationStyle": "custom", "navigationBarTitleText": "邀请好友" }
        },
        {
            "path": "pages/promotion/faq",
            "style": { "navigationBarTitleText": "常见问题" }
        },
        {
            "path": "pages/partner/index",
            "style": { "navigationStyle": "custom", "navigationBarTitleText": "我的小店" }
        },
        {
            "path": "pages/partner/settings",
            "style": { "navigationStyle": "custom", "navigationBarTitleText": "店铺设置" }
        },
        {
            "path": "pages/partner/buttons",
            "style": { "navigationStyle": "custom", "navigationBarTitleText": "业务按钮" }
        },
        {
            "path": "pages/partner/goods",
            "style": { "navigationBarTitleText": "选择商品" }
        },
        {
            "path": "pages/setting/index",
            "style": { "navigationBarTitleText": "设置" }
        },
        {
            "path": "pages/profile/index",
            "style": { "navigationBarTitleText": "个人资料" }
        },
        {"path": "pages/movie/seats", "style": {"navigationBarTitleText": "选择座位"}},
        {"path": "pages/movie/ticket", "style": {"navigationBarTitleText": "我的影票"}},
        {"path": "pages/dining/order", "style": {"navigationBarTitleText": "点餐订单", "navigationBarBackgroundColor": "#EDFC9B", "navigationBarTextStyle": "black"}},
        {
            "path": "pages/movie/index",
            "style": { "navigationStyle": "custom", "navigationBarTitleText": "特惠电影" }
        },
        {
            "path": "pages/dining/brand",
            "style": { "navigationStyle": "custom", "navigationBarTitleText": "到店点餐" }
        },
        {
            "path": "pages/dining/index",
            "style": { "navigationStyle": "custom", "navigationBarTitleText": "选择餐厅" }
        },
        {
            "path": "pages/dining/menu",
            "style": { "navigationStyle": "custom", "navigationBarTitleText": "自助点餐", "disableScroll": true }
        },
        {
            "path": "pages/mayi/index",
            "style": { "navigationBarTitleText": "蚂蚁星球" }
        },
        {
            "path": "pages/catalog/index",
            "style": { "navigationBarTitleText": "美团到店" }
        },
        {
            "path": "pages/orders/index",
            "style": {
                "navigationBarTitleText": "我的订单"
            }
        }
    ]
},
// PAGE_END
PAGES
];
