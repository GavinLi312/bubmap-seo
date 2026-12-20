<?php

namespace Bubmap\Seo\Tests;

use Bubmap\Seo\SeoServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;
use Workbench\App\Models\Post;

abstract class TestCase extends Orchestra
{
    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            ...parent::getPackageProviders($app),
            SeoServiceProvider::class,
            LaravelDataServiceProvider::class,
            MediaLibraryServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.name', 'Bubmap');
        $app['config']->set('app.url', 'http://localhost');
        $app['config']->set('seo.subjects', [
            'post' => Post::class,
        ]);
        $app['config']->set('seo.sitemap.subjects', [
            Post::class,
        ]);
    }

    /**
     * A head only carries `index,follow` in production, so a test that asserts
     * the production rules has to say the app is running there.
     */
    protected function pretendProduction(): void
    {
        $this->app['env'] = 'production';
    }
}
