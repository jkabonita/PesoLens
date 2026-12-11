<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\IdentityAssetController;
use App\Http\Controllers\MoneyController;
use App\Http\Controllers\MoneyExportController;
use Illuminate\Support\Facades\Route;

Route::get('/', MoneyController::class);
Route::get('/identity/{name}', IdentityAssetController::class);
Route::get('/wages', DashboardController::class);
foreach (['economy', 'exchange', 'budgets', 'banks', 'fuel', 'news', 'taxes', 'location'] as $topic) {
    Route::get('/'.$topic, MoneyController::class)->defaults('topic', $topic);
}
Route::get('/sources', MoneyController::class)->defaults('topic', 'source-health');
Route::get('/exports/regional-data.csv', ExportController::class)->middleware('throttle:30,1');
Route::get('/exports/money.csv', MoneyExportController::class)->middleware('throttle:30,1');
