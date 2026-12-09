<?php
use app\adminapi\middleware\AdminCheckRole;
use app\adminapi\middleware\AdminCheckToken;
use app\adminapi\middleware\AdminLog;
use think\facade\Route;

Route::group('baijia_tools', function () {
    Route::get('kfc/supply','addon\baijia_tools\app\adminapi\controller\KfcSupplyConfig@read');
    Route::put('kfc/supply','addon\baijia_tools\app\adminapi\controller\KfcSupplyConfig@edit');
    Route::get('home/banners','addon\baijia_tools\app\adminapi\controller\HomeBanner@read');
    Route::put('home/banners','addon\baijia_tools\app\adminapi\controller\HomeBanner@edit');
    Route::get('partner/shops','addon\baijia_tools\app\adminapi\controller\PartnerShop@lists');
    Route::post('partner/shops','addon\baijia_tools\app\adminapi\controller\PartnerShop@bind');
    Route::put('partner/shops/:id/status','addon\baijia_tools\app\adminapi\controller\PartnerShop@status');
    Route::get('partner/net','addon\baijia_tools\app\adminapi\controller\PartnerShop@held');
    Route::post('partner/net','addon\baijia_tools\app\adminapi\controller\PartnerShop@confirmNet');
    Route::get('partner/reversals','addon\baijia_tools\app\adminapi\controller\PartnerShop@reversals');
})->middleware([AdminCheckToken::class,AdminCheckRole::class,AdminLog::class]);
