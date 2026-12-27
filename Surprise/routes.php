<?php

use Illuminate\Support\Facades\Route;
use Modules\Surprise\Http\Controllers\Admin\SurpriseSettingController;
use Modules\Surprise\Http\Controllers\SurpriseController;

Route::middleware('web')->group(function () {
    Route::get('/surprise', [SurpriseController::class, 'index'])->name('surprise');
    Route::post('/surprise', [SurpriseController::class, 'store'])->name('surprise.store');
});

Route::middleware(['web', 'check.admin:boss', 'admin.logger'])
    ->prefix('admin')
    ->controller(SurpriseSettingController::class)
    ->name('surprise.')
    ->group(function () {
        Route::get('/surprise-settings', 'index')->name('settings');
        Route::post('/surprise-settings', 'update')->name('settings.update');
    });
