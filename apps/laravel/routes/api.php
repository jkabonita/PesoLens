<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\MoneyController;
use App\Http\Controllers\TaxController;
use App\Services\HostedRefresh;
use App\Services\PublicAnswers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/v1/dashboard', DashboardController::class)->middleware('throttle:60,1,dashboard');
Route::get('/v1/money', MoneyController::class)->middleware('throttle:60,1,money');
Route::get('/v1/refresh-status', function (HostedRefresh $refresh) {
    return response()->json([
        'enabled' => (bool) config('sahodcheck.hosted_refresh'),
        'jobs' => $refresh->status(),
    ])->header('Cache-Control', 'no-store');
})->middleware('throttle:30,1,refresh-status');
Route::post('/v1/taxes/calculate', TaxController::class)->middleware('throttle:30,1,taxes');
Route::post('/v1/location/map', [LocationController::class, 'map'])->middleware('throttle:10,1,location-map');
Route::post('/v1/location/device', [LocationController::class, 'device'])->middleware('throttle:5,1,location-device');

Route::post('/v1/ask', function (Request $request, PublicAnswers $answers) {
    $input = $request->validate(['question' => 'required|string|min:2|max:180']);

    return response()->json($answers->answer($input['question']))->header('Cache-Control', 'no-store');
})->middleware('throttle:30,1,ask');
