<?php

use Illuminate\Support\Facades\Route;
use Modules\Reaction\Http\Controllers\Admin\ReactionPanelController;
use Modules\Reaction\Http\Controllers\Admin\ReactionSettingController;
use Modules\Reaction\Http\Controllers\ReactionController;

Route::middleware(['web', 'check.user'])->group(function () {
    Route::post('/ajax/reaction', [ReactionController::class, 'react'])->name('reaction.react');
});

Route::middleware(['web', 'check.admin:boss', 'admin.logger'])
    ->prefix('admin')
    ->name('reaction.')
    ->group(function () {
        Route::controller(ReactionPanelController::class)
            ->name('admin.')
            ->group(function () {
                Route::get('/reactions', 'index')->name('index');
                Route::post('/reactions', 'store')->name('store');
                Route::put('/reactions', 'update')->name('update');
                Route::delete('/reactions/{id}', 'delete')->whereNumber('id')->name('delete');
            });

        Route::controller(ReactionSettingController::class)->group(function () {
            Route::get('/reaction-settings', 'index')->name('settings');
            Route::post('/reaction-settings', 'update')->name('settings.update');
        });
    });
