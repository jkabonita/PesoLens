<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeploymentStatusController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\MoneyController;
use App\Http\Controllers\TaxController;
use Illuminate\Support\Facades\Route;

Route::get('/v1/dashboard', DashboardController::class)->middleware('throttle:60,1');
Route::get('/v1/status', DeploymentStatusController::class)->middleware('throttle:60,1');
Route::get('/v1/money', MoneyController::class)->middleware('throttle:60,1');
Route::post('/v1/taxes/calculate', TaxController::class)->middleware('throttle:30,1');
Route::post('/v1/location/map', [LocationController::class, 'map'])->middleware('throttle:10,1');
Route::post('/v1/location/device', [LocationController::class, 'device'])->middleware('throttle:5,1');
