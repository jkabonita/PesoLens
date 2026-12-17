<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\MoneyController;
use App\Http\Controllers\MoneyExportController;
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
