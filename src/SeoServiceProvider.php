<?php

namespace Bubmap\Seo;

use Bubmap\Seo\Builders\SeoBuilder;
use Bubmap\Seo\Models\SeoMeta;
use Bubmap\Seo\Policies\SeoMetaPolicy;
use Bubmap\Seo\Support\SeoSubjectRegistry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class SeoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/seo.php', 'seo');

        $this->app->singleton(SeoSubjectRegistry::class);
        $this->app->singleton(SeoBuilder::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        // The sitemap is a public file at the site root rather than an admin
        // endpoint, so it travels in its own route file with no middleware.
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'seo');

        Gate::policy(SeoMeta::class, SeoMetaPolicy::class);

        $this->publishes([
            __DIR__.'/../config/seo.php' => config_path('seo.php'),
        ], 'seo-config');

        // The host owns the migration timestamp, so the table is created in the
        // host's own migration run rather than through loadMigrationsFrom().
        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'seo-migrations');
    }
}
