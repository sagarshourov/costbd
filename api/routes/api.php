<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ObservationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('home',[CatalogController::class,'home']);
    Route::get('stores/{slug}/page', [CatalogController::class,'storePage']);
    Route::get('brands', [CatalogController::class,'brands']);
    Route::get('brands/{slug}', [CatalogController::class,'brand']);
    Route::get('menu', [CatalogController::class, 'menu']);
    Route::get('products', [CatalogController::class, 'index']);
    Route::get('products/{slug}', [CatalogController::class, 'show']);
    Route::get('sitemap', [CatalogController::class, 'sitemap']);
    Route::get('go/{id}', [CatalogController::class, 'visit'])->whereNumber('id');
    Route::post('stores/{slug}/observations', ObservationController::class)->middleware('throttle:120,1');
});
Route::get('v1/coupons',[\App\Http\Controllers\PromotionController::class,'publicCoupons']);

Route::get('v1/publisher-go/{code}', [CatalogController::class,'publisherVisit'])->whereUuid('code')->middleware('throttle:120,1');
Route::post('v1/affiliate/callback/{store}', [\App\Http\Controllers\AffiliateController::class,'callback'])->middleware('throttle:120,1');

Route::post('v1/newsletter', [CatalogController::class, 'subscribe'])->middleware('throttle:5,1');
