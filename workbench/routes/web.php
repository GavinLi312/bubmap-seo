<?php

use Bubmap\Seo\Builders\SeoBuilder;
use Bubmap\Seo\Data\BreadcrumbItemData;
use Bubmap\Seo\Data\SeoFactsData;
use Illuminate\Support\Facades\Route;
use Workbench\App\Models\Post;

/*
 * Two pages to look at while serving the workbench: the home page, which no
 * model owns, and a post, whose head resolves through the full chain.
 */
Route::get('/', function (SeoBuilder $seo) {
    return response()->json($seo->page('home', new SeoFactsData(
        title: 'Bubmap',
        description: 'Find a baby change room near you.',
        breadcrumbs: [new BreadcrumbItemData('Home')],
        facts: ['page' => 'home'],
    ))->toArray());
});

Route::get('/posts/{post}', function (Post $post, SeoBuilder $seo) {
    return response()->json($seo->for($post)->toArray());
});
