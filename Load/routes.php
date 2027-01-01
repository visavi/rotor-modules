<?php

use Illuminate\Support\Facades\Route;
use Modules\Load\Http\Controllers\Admin\LoadController as AdminLoadController;
use Modules\Load\Http\Controllers\Admin\LoadSettingController;
use Modules\Load\Http\Controllers\Api\DownApiController;
use Modules\Load\Http\Controllers\Load\ActiveController;
use Modules\Load\Http\Controllers\Load\DownController;
use Modules\Load\Http\Controllers\Load\LoadController;
use Modules\Load\Http\Controllers\Load\NewController;

/* Редиректы */
Route::redirect('/down', '/downs', 301);
Route::redirect('/down/{id}', '/downs/{id}', 301);
Route::redirect('/loads/search', '/search', 301);
Route::redirect('/loads/top', '/downs?sort=rating', 301);
Route::redirect('/downs/comments/{id}', '/downs/{id}', 301);
Route::redirect('/downs/comment/{id}/{cid}', '/downs/{id}?cid={cid}', 301);
Route::redirect('/downs/end/{id}', '/downs/{id}', 301);
Route::redirect('/downs/rss/{id}', '/downs/{id}', 301);
Route::redirect('/downs/{id}/rss', '/downs/{id}', 301);
Route::get('/downs/zip/{id}', [DownController::class, 'redirectZip'])->name('downs.zip-legacy');
Route::get('/downs/zip/{id}/{fid}', [DownController::class, 'redirectZip'])->name('downs.zip-legacy-file');

/* Категории загрузок */
Route::middleware('web')->group(function () {
    Route::prefix('loads')
        ->name('loads.')
        ->group(function () {
            Route::get('/', [LoadController::class, 'index'])->name('index');
            Route::get('/{id}', [LoadController::class, 'load'])->name('load');
            Route::get('/rss', [LoadController::class, 'rss'])->name('rss');
        });

    /* Загрузки */
    Route::prefix('downs')
        ->name('downs.')
        ->group(function () {
            Route::get('/', [NewController::class, 'files'])->name('new-files');
            Route::get('/comments', [NewController::class, 'comments'])->name('new-comments');

            // Страницы пользователя — только авторизованным
            Route::get('/active/files', [ActiveController::class, 'files'])->middleware('check.user')->name('active-files');
            Route::get('/active/comments', [ActiveController::class, 'comments'])->middleware('check.user')->name('active-comments');

            Route::get('/{id}', [DownController::class, 'view'])->name('view');
            Route::post('/{id}/comments', [DownController::class, 'storeComment'])->name('add-comment');

            Route::get('/{id}/download/{fid}', [DownController::class, 'download'])->name('download');
            Route::get('/{id}/link/{lid}', [DownController::class, 'downloadLink'])->whereNumber('lid')->name('download-link');

            // Просмотр архивов — только авторизованным
            Route::get('/{id}/zip/{fid}', [DownController::class, 'zip'])->middleware('check.user')->name('zip');
            Route::get('/{id}/zip/{fid}/{zid}', [DownController::class, 'zipView'])->middleware('check.user')->whereNumber('zid')->name('zip-view');

            Route::middleware('check.user')->group(function () {
                Route::get('/create', [DownController::class, 'create'])->name('create');
                Route::post('/create', [DownController::class, 'store']);
                Route::get('/{id}/edit', [DownController::class, 'edit'])->name('edit');
                Route::post('/{id}/edit', [DownController::class, 'update']);
                Route::post('/{id}/buy', [DownController::class, 'buy'])->name('buy');
                Route::post('/{id}/price', [DownController::class, 'price'])->name('price');
            });
        });
});

/* Административная панель */
Route::middleware(['web', 'check.admin', 'admin.logger'])
    ->prefix('admin')
    ->group(function () {
        /* Загрузки */
        Route::controller(AdminLoadController::class)
            ->prefix('loads')
            ->name('admin.loads.')
            ->group(function () {
                Route::get('/', 'index')->name('index');

                // Строго до GET /{id}: иначе сортировка ушла бы в load с id = 'sort'
                // Разделы, сортировка и пересчёт — только boss
                Route::middleware('check.admin:boss')->group(function () {
                    Route::post('/sort', 'sort')->name('sort');
                    Route::post('/create', 'create')->name('create');
                    Route::get('/{id}/edit', 'edit')->name('edit');
                    Route::post('/{id}/edit', 'update');
                    Route::delete('/{id}/delete', 'delete')->name('delete');
                    Route::post('/restatement', 'restatement')->name('restatement');
                });

                Route::get('/{id}', 'load')->name('load');
            });

        Route::controller(AdminLoadController::class)
            ->prefix('downs')
            ->name('admin.downs.')
            ->group(function () {
                Route::get('/{id}/edit', 'editDown')->name('edit');
                Route::post('/{id}/edit', 'updateDown');
                Route::get('/new', 'new')->name('new');
                Route::get('/purchases', 'purchases')->middleware('check.admin:moder')->name('purchases');
                Route::post('/{id}/publish', 'publish')->middleware('check.admin:admin')->name('publish');
                Route::delete('/delete/{id}', 'deleteDown')->middleware('check.admin:boss')->name('delete');
            });

        /* Настройки */
        Route::get('/load-settings', [LoadSettingController::class, 'index'])->name('load.settings');
        Route::post('/load-settings', [LoadSettingController::class, 'update'])->name('load.settings.update');
    });

/* ---- API роуты ---- */
// Токен необязателен: гость читает загрузку, авторизованный получает ещё и свой голос
Route::middleware(['api', 'check.token.optional'])
    ->prefix('api')
    ->group(function () {
        Route::get('/downs', [DownApiController::class, 'index']);
        Route::get('/downs/{id}', [DownApiController::class, 'view']);
        Route::get('/loads', [DownApiController::class, 'categories']);
    });

// Создание и правка — только с токеном
Route::middleware(['api', 'check.token'])
    ->prefix('api')
    ->group(function () {
        Route::post('/downs', [DownApiController::class, 'store']);
        Route::patch('/downs/{id}', [DownApiController::class, 'update']);
        Route::post('/downs/{id}/buy', [DownApiController::class, 'buy']);
    });
