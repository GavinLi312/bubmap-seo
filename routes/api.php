<?php

use Bubmap\Seo\Http\Controllers\SeoMetaController;
use Illuminate\Support\Facades\Route;

/*
 * The admin endpoints for SEO overrides.
 *
 * The prefix, the name prefix and the middleware all come from config, so the
 * package stays mountable wherever the host's admin panel happens to live.
 */
Route::middleware((array) config('seo.middleware'))
    ->prefix((string) config('seo.path'))
    ->name((string) config('seo.name_prefix'))
    ->group(function (): void {
        Route::get('seo/{subject}/{id}', [SeoMetaController::class, 'show'])
            ->name('seo.show')
            ->whereNumber('id');

        Route::put('seo/{subject}/{id}', [SeoMetaController::class, 'update'])
            ->name('seo.update')
            ->whereNumber('id');
    });
