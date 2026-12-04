<?php

use Illuminate\Support\Facades\Route;
use Webwizardsusa\Tus\Http\Controllers\TusController;

Route::prefix(config('tus.routes.prefix', 'tus'))
    ->middleware(config('tus.routes.middleware', ['web']))
    ->name('tus.')
    ->group(function (): void {
        Route::match(['OPTIONS'], '{profile}', [TusController::class, 'options'])->name('options');
        Route::post('{profile}', [TusController::class, 'create'])->name('create');
        Route::match(['HEAD'], '{profile}/{upload}', [TusController::class, 'head'])->name('head');
        Route::patch('{profile}/{upload}', [TusController::class, 'patch'])->name('patch');
        Route::delete('{profile}/{upload}', [TusController::class, 'delete'])->name('delete');
    });
