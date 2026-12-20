<?php

use Bubmap\Seo\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;

/*
 * The crawler-facing files the package owns.
 *
 * They sit at the site root because that is where a search engine looks, and
 * they carry no middleware: nothing on them is private.
 */
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('seo.sitemap');

Route::get('/sitemap-{page}.xml', [SitemapController::class, 'page'])
    ->whereNumber('page')
    ->name('seo.sitemap.page');
