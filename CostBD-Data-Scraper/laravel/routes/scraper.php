<?php
use App\Http\Controllers\ScraperImportController;
use Illuminate\Support\Facades\Route;

Route::post('/scraper/products/bulk', ScraperImportController::class)->middleware('throttle:60,1');
