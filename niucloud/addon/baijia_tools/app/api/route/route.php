<?php
use app\api\middleware\ApiChannel;
use app\api\middleware\ApiCheckToken;
use app\api\middleware\ApiLog;
use think\facade\Route;

// Login is optional: logged-in members get their own sid for order attribution.
Route::group('baijia_tools', function () {
    Route::get('movie/seats', 'addon\baijia_tools\app\api\controller\MovieOrder@seats');
    Route::get('native/kfc-item', 'addon\baijia_tools\app\api\controller\NativeCatalog@kfcItem');
    Route::get('native/kfc', 'addon\baijia_tools\app\api\controller\NativeCatalog@kfc');
    Route::get('native/dining-item', 'addon\baijia_tools\app\api\controller\NativeCatalog@diningItem');
    Route::get('native/dining', 'addon\baijia_tools\app\api\controller\NativeCatalog@dining');
    Route::get('native/movies', 'addon\baijia_tools\app\api\controller\NativeCatalog@movies');
    Route::get('kfc/notify-config', 'addon\baijia_tools\app\api\controller\KfcOrder@notifyConfig');
    Route::get('dining/catalog', 'addon\baijia_tools\app\api\controller\Dining@catalog');
    Route::get('meituan/products', 'addon\baijia_tools\app\api\controller\Meituan@products');
    Route::get('meituan/link', 'addon\baijia_tools\app\api\controller\Meituan@link');
    Route::get('jtk/acts', 'addon\baijia_tools\app\api\controller\Jtk@acts');
    Route::get('jtk/link', 'addon\baijia_tools\app\api\controller\Jtk@link');
    Route::get('weather', 'addon\baijia_tools\app\api\controller\Weather@current');
    Route::get('location/city', 'addon\baijia_tools\app\api\controller\Location@city');
    Route::get('home/banners', 'addon\baijia_tools\app\api\controller\HomeBanner@index');
})->middleware(ApiChannel::class)
    ->middleware(ApiCheckToken::class, false)
    ->middleware(ApiLog::class);

// Member's own rebate orders: login required.
Route::group('baijia_tools', function () {
    Route::post('kfc/checkout', 'addon\baijia_tools\app\api\controller\KfcOrder@checkout');
    Route::post('kfc/pay', 'addon\baijia_tools\app\api\controller\KfcOrder@pay');
    Route::get('kfc/detail', 'addon\baijia_tools\app\api\controller\KfcOrder@detail');
    Route::get('kfc/orders', 'addon\baijia_tools\app\api\controller\KfcOrder@orders');
    Route::post('movie/checkout', 'addon\baijia_tools\app\api\controller\MovieOrder@checkout');
    Route::post('movie/pay', 'addon\baijia_tools\app\api\controller\MovieOrder@pay');
    Route::get('movie/detail', 'addon\baijia_tools\app\api\controller\MovieOrder@detail');
    Route::get('movie/orders', 'addon\baijia_tools\app\api\controller\MovieOrder@orders');
    Route::get('mayi/launch', 'addon\baijia_tools\app\api\controller\Mayi@launch');
    Route::get('mayi/orders', 'addon\baijia_tools\app\api\controller\Mayi@orders');
    Route::get('cps/orders', 'addon\baijia_tools\app\api\controller\CpsOrder@orders');
    Route::get('cps/summary', 'addon\baijia_tools\app\api\controller\CpsOrder@summary');
    Route::get('distribution/orders', 'addon\baijia_tools\app\api\controller\Distribution@orders');
    Route::get('distribution/fans', 'addon\baijia_tools\app\api\controller\Distribution@fans');
    Route::get('distribution/summary', 'addon\baijia_tools\app\api\controller\Distribution@summary');
    Route::get('distribution/qrcode', 'addon\baijia_tools\app\api\controller\Distribution@qrcode');
    Route::post('distribution/bind-referrer', 'addon\baijia_tools\app\api\controller\Distribution@bindReferrer');
    Route::get('promotion/fans', 'addon\baijia_tools\app\api\controller\CpsOrder@fans');
    Route::get('profile', 'addon\baijia_tools\app\api\controller\Profile@get');
    Route::post('profile', 'addon\baijia_tools\app\api\controller\Profile@save');
    Route::get('partner/shop', 'addon\baijia_tools\app\api\controller\Partner@shop');
    Route::post('partner/settings', 'addon\baijia_tools\app\api\controller\Partner@settings');
    Route::get('partner/buttons', 'addon\baijia_tools\app\api\controller\Partner@buttons');
    Route::post('partner/buttons', 'addon\baijia_tools\app\api\controller\Partner@saveButton');
    Route::post('partner/buttons/delete', 'addon\baijia_tools\app\api\controller\Partner@deleteButton');
    Route::get('partner/goods', 'addon\baijia_tools\app\api\controller\Partner@goods');
    Route::post('partner/goods', 'addon\baijia_tools\app\api\controller\Partner@saveGoods');
    Route::get('partner/orders', 'addon\baijia_tools\app\api\controller\Partner@orders');
    Route::get('partner/income', 'addon\baijia_tools\app\api\controller\Partner@income');
    Route::get('partner/qrcode', 'addon\baijia_tools\app\api\controller\Partner@qrcode');
})->middleware(ApiChannel::class)
    ->middleware(ApiCheckToken::class, true)
    ->middleware(ApiLog::class);
