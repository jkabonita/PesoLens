<?php

use App\Http\Controllers\AskController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\MoneyController;
use App\Http\Controllers\MoneyExportController;
use App\Http\Controllers\TaxController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/healthz', function () {
    try {
        $ready = DB::table('wage_rates')->exists() && DB::table('money_records')->exists();

        return response()->json(['status' => $ready ? 'ok' : 'initializing', 'database' => DB::connection()->getDriverName(),
            'revision' => config('sahodcheck.revision')], $ready ? 200 : 503);
    } catch (Throwable $e) {
        return response()->json(['status' => 'unavailable'], 503);
    }
});

Route::get('/', MoneyController::class);
Route::view('/about', 'about', ['pageTitle' => 'About PesoLens'])->name('about');
Route::get('/wages', DashboardController::class);
foreach (['economy', 'exchange', 'global', 'budgets', 'banks', 'fuel', 'news', 'crypto', 'taxes', 'location'] as $topic) {
    Route::get('/'.$topic, MoneyController::class)->defaults('topic', $topic);
}
Route::get('/sources', MoneyController::class)->defaults('topic', 'source-health');
Route::get('/exports/regional-data.csv', ExportController::class)->middleware('throttle:30,1');
Route::get('/exports/money.csv', MoneyExportController::class)->middleware('throttle:30,1');

// Public interactive tools: session cookies and request-forgery protection come from the web group.
// These return only the result of a validated request, never the bulk dataset or worker status.
Route::prefix('tools')->group(function () {
    Route::post('/ask', AskController::class)->middleware('throttle:30,1,ask');
    Route::post('/taxes/calculate', TaxController::class)->middleware('throttle:30,1,taxes');
    Route::post('/location/map', [LocationController::class, 'map'])->middleware('throttle:10,1,location-map');
    Route::post('/location/ip', [LocationController::class, 'ip'])->middleware('throttle:5,1,location-ip');
    Route::post('/location/device', [LocationController::class, 'device'])->middleware('throttle:5,1,location-device');
});
