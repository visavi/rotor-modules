<?php

use Illuminate\Support\Facades\Route;
use Modules\Privacy\Http\Controllers\Admin\CookieSettingController;
use Modules\Privacy\Http\Controllers\Admin\PrivacyTextController;
use Modules\Privacy\Http\Controllers\PrivacyController;

Route::middleware('web')->group(function () {
    Route::get('/privacy', [PrivacyController::class, 'index'])->name('privacy.index');
    Route::get('/privacy/policy', [PrivacyController::class, 'policy'])->name('privacy.policy');
});

Route::middleware(['web', 'check.admin:boss', 'admin.logger'])
    ->prefix('admin/privacy')
    ->controller(PrivacyTextController::class)
    ->name('privacy.admin.')
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store');
        Route::get('/policy', 'policy')->name('policy');
        Route::post('/policy', 'storePolicy');
        Route::get('/cookies', [CookieSettingController::class, 'index'])->name('cookies');
        Route::post('/cookies', [CookieSettingController::class, 'update']);
        Route::get('/{id}', 'show')->name('show');
    });
