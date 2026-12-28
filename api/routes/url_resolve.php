<?php

use App\Http\Controllers\UrlResolveController;
use Illuminate\Support\Facades\Route;

Route::get('/url_resolve', [UrlResolveController::class, 'index'])->name('url-resolve.index');
Route::post('/url_resolve', [UrlResolveController::class, 'step'])
    ->middleware('throttle:60,1')->name('url-resolve.step');
