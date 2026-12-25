<?php

use Illuminate\Support\Facades\Route;
use Modules\NewYear\Http\Controllers\Admin\NewYearSettingController;

Route::middleware(['web', 'check.admin:boss', 'admin.logger'])
    ->prefix('admin')
    ->controller(NewYearSettingController::class)
    ->name('new-year.')
    ->group(function () {
        Route::get('/new-year-settings', 'index')->name('settings');
        Route::post('/new-year-settings', 'update')->name('settings.update');
    });
