<?php

use App\Http\Controllers\AlertRuleController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CallController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ModelPriceController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'create'])->name('login');
    Route::post('login', [AuthController::class, 'store'])->middleware('throttle:6,1');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthController::class, 'destroy'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('calls', [CallController::class, 'index'])->name('calls.index');
    Route::get('calls/{call}', [CallController::class, 'show'])->name('calls.show');
    Route::post('calls/{call}/rating', [CallController::class, 'rate'])->name('calls.rate');

    Route::get('prices', [ModelPriceController::class, 'index'])->name('prices.index');
    Route::post('prices', [ModelPriceController::class, 'store'])->name('prices.store');

    Route::get('alerts', [AlertRuleController::class, 'index'])->name('alerts.index');
    Route::post('alerts', [AlertRuleController::class, 'store'])->name('alerts.store');
    Route::post('alerts/evaluate', [AlertRuleController::class, 'evaluate'])->name('alerts.evaluate');
    Route::put('alerts/{rule}', [AlertRuleController::class, 'update'])->name('alerts.update');
    Route::delete('alerts/{rule}', [AlertRuleController::class, 'destroy'])->name('alerts.destroy');

    Route::get('tokens', [ApiTokenController::class, 'index'])->name('tokens.index');
    Route::post('tokens', [ApiTokenController::class, 'store'])->name('tokens.store');
    Route::delete('tokens/{token}', [ApiTokenController::class, 'destroy'])->name('tokens.destroy');
});
