<?php

use App\Http\Controllers\Api\CallController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['ingest', 'throttle:600,1'])->group(function () {
    Route::post('calls', [CallController::class, 'store']);
    Route::post('calls/batch', [CallController::class, 'batch']);
    Route::post('calls/{call}/feedback', [CallController::class, 'feedback']);
});
