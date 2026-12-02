<?php
use app\adminapi\middleware\AdminCheckRole;
use app\adminapi\middleware\AdminCheckToken;
use app\adminapi\middleware\AdminLog;
use think\facade\Route;

Route::group('baijia_tools', function () {
    Route::get('kfc/supply','addon\baijia_tools\app\adminapi\controller\KfcSupplyConfig@read');
    Route::put('kfc/supply','addon\baijia_tools\app\adminapi\controller\KfcSupplyConfig@edit');
})->middleware([AdminCheckToken::class,AdminCheckRole::class,AdminLog::class]);
