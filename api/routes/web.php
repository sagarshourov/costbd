<?php

use App\Http\Controllers\PortalController;
use Illuminate\Support\Facades\Route;

Route::prefix('panel-api')->controller(PortalController::class)->group(function () {
    Route::post('google-start','googleStart')->middleware('throttle:panel-verify');
    Route::post('google-finish','googleFinish')->middleware('throttle:panel-verify');
    Route::get('session', 'session');
    Route::post('login', 'login')->middleware('throttle:panel-login');
    Route::post('login-verify', 'verifyLogin')->middleware('throttle:panel-verify');
    Route::post('register', 'register')->middleware('throttle:panel-login');
    Route::post('logout', 'logout');
    Route::match(['get','post'],'homepage','homepage');
    Route::get('homepage-search','homepageSearch')->middleware('throttle:120,1');
    Route::get('admin-summary', 'adminSummary');
    Route::get('admin-products', 'adminProducts');
    Route::get('admin-records', 'adminRecords');
    Route::get('dashboard', 'dashboard');
    Route::post('profile', 'profile');
    Route::match(['get','post'],'store-page','storePage');
    Route::post('watch', 'watch');
    Route::post('offer', 'offer');
    Route::post('product', 'product');
    Route::get('product-search', 'productSearch')->middleware('throttle:120,1');
    Route::post('merge-product', 'mergeProduct');
    Route::post('bulk-products', 'bulkProducts');
    Route::post('bulk-merge-products', 'bulkMergeProducts');
    Route::post('auto-merge-product','autoMergeProduct');
    Route::post('archive-vendor-product','archiveVendorProduct');
    Route::get('vendor-matches','vendorMatches');
    Route::post('match-request','matchRequest')->middleware('throttle:20,1');
    Route::post('review-match','reviewMatch');
    Route::post('category', 'category');
    Route::post('brand','brand');
    Route::post('store','store');
    Route::post('vendor','vendor');
    Route::post('moderate', 'moderate');
});

Route::prefix('panel-api')->controller(\App\Http\Controllers\CommerceController::class)->group(function(){
 Route::post('checkout','checkout')->middleware('throttle:20,1');
 Route::get('orders','orders');
 Route::post('order-status','status');
});

Route::prefix('panel-api')->controller(\App\Http\Controllers\PromotionController::class)->group(function(){
 Route::get('promotions','index'); Route::post('deal','deal'); Route::post('coupon','coupon'); Route::get('alerts','alerts'); Route::post('alert','alert');
});
Route::prefix('panel-api')->controller(\App\Http\Controllers\PaymentController::class)->group(function(){
 Route::get('payment-methods','methods');Route::post('payment-methods','save');Route::get('payments','index');Route::post('payment-review','review');
});
Route::prefix('panel-api')->controller(\App\Http\Controllers\ShippingController::class)->group(function(){Route::get('couriers','index');Route::post('couriers','save');});
Route::post('panel-api/returns', [\App\Http\Controllers\ReturnController::class,'save']);

Route::get('panel-api/finance',[\App\Http\Controllers\FinanceController::class,'index']);
Route::post('panel-api/finance',[\App\Http\Controllers\FinanceController::class,'save']);

Route::prefix('panel-api')->controller(\App\Http\Controllers\AffiliateController::class)->group(function(){
 Route::get('affiliate','index'); Route::post('affiliate-report','report'); Route::post('affiliate-review','review');
});
Route::prefix('panel-api')->controller(\App\Http\Controllers\PublisherController::class)->group(function(){
 Route::get('publisher','index');Route::post('publisher-apply','apply');Route::post('publisher-link','link');Route::get('publishers','admin');Route::post('publisher-review','review');
});

Route::post('panel-api/finance/withdraw', [\App\Http\Controllers\FinanceController::class,'withdraw'])->middleware('throttle:10,1');

Route::post('panel-api/finance/review', [\App\Http\Controllers\FinanceController::class,'review'])->middleware('throttle:20,1');
Route::post('panel-api/security', [PortalController::class,'security'])->middleware('throttle:6,1');

Route::get('panel-api/csv-sections',[\App\Http\Controllers\CsvController::class,'index']);
Route::get('panel-api/csv-download',[\App\Http\Controllers\CsvController::class,'download']);
Route::post('panel-api/csv-match',[\App\Http\Controllers\CsvController::class,'matches'])->middleware('throttle:60,1');
Route::post('panel-api/csv-import',[\App\Http\Controllers\CsvController::class,'upload'])->middleware('throttle:120,1');

Route::match(['get','post'],'panel-api/footer-settings',[\App\Http\Controllers\FooterSettings::class,'manage']);

// CostBD admin URL resolver
require __DIR__.'/url_resolve.php';
