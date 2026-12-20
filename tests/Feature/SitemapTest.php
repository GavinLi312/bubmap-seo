<?php

use Bubmap\Seo\Models\SeoMeta;
use Bubmap\Seo\Sitemap\SitemapBuilder;
use Bubmap\Seo\Tests\Fixtures\ArchivePost;
use Bubmap\Seo\Tests\Fixtures\MirroredPost;
use Illuminate\Support\Facades\Cache;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;

/**
 * @return list<array{loc: string, lastmod: string|null}>
 */
function sitemapLocations(string $xml): array
{
    $document = new DOMDocument;
    $document->loadXML($xml);

    $locations = [];

    foreach ($document->getElementsByTagName('url') as $url) {
        $lastmod = $url->getElementsByTagName('lastmod')->item(0);

        $locations[] = [
            'loc' => $url->getElementsByTagName('loc')->item(0)?->textContent ?? '',
            'lastmod' => $lastmod?->textContent,
        ];
    }

    return $locations;
}

/**
 * @return list<array{loc: string, lastmod: string|null}>
 */
function sitemapShards(string $xml): array
{
    $document = new DOMDocument;
    $document->loadXML($xml);

    $shards = [];

    foreach ($document->getElementsByTagName('sitemap') as $sitemap) {
        $lastmod = $sitemap->getElementsByTagName('lastmod')->item(0);

        $shards[] = [
            'loc' => $sitemap->getElementsByTagName('loc')->item(0)?->textContent ?? '',
            'lastmod' => $lastmod?->textContent,
        ];
    }

    return $shards;
}

it('publishes nothing outside production', function () {
    Post::factory()->create();

    $index = $this->get('/sitemap.xml')->assertOk();

    expect($index->headers->get('Content-Type'))->toBe('application/xml; charset=UTF-8')
        ->and($index->getContent())->toContain('<urlset')->not->toContain('<sitemapindex')
        ->and(sitemapLocations($index->getContent()))->toBe([]);

    $this->get('/sitemap-1.xml')->assertNotFound();
});

it('lists published posts in the sitemap shard', function () {
    $this->pretendProduction();

    $older = Post::factory()->create(['updated_at' => '2026-11-01 09:00:00']);
    $newer = Post::factory()->create(['updated_at' => '2026-11-20 15:30:00']);

    $response = $this->get('/sitemap-1.xml')->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/xml; charset=UTF-8')
        ->and(sitemapLocations($response->getContent()))->toBe([
            ['loc' => 'http://localhost/posts/'.$older->slug, 'lastmod' => '2026-11-01T09:00:00+00:00'],
            ['loc' => 'http://localhost/posts/'.$newer->slug, 'lastmod' => '2026-11-20T15:30:00+00:00'],
        ]);
});

it('leaves out the pages a crawler should not be sent to', function () {
    $this->pretendProduction();

    $published = Post::factory()->create();
    Post::factory()->draft()->create();
    Post::factory()->unlisted()->create();

    $pinnedNoindex = Post::factory()->create();
    SeoMeta::factory()->for($pinnedNoindex, 'seoable')->create(['robots' => 'noindex,nofollow']);

    $draftSuggestion = Post::factory()->create();
    SeoMeta::factory()->for($draftSuggestion, 'seoable')->create([
        'robots' => 'noindex,nofollow',
        'is_draft' => true,
    ]);

    $locations = sitemapLocations($this->get('/sitemap-1.xml')->getContent());

    expect(array_column($locations, 'loc'))->toBe([
        'http://localhost/posts/'.$published->slug,
        'http://localhost/posts/'.$draftSuggestion->slug,
    ]);
});

it('lists shards in the sitemap index with the newest change of each', function () {
    $this->pretendProduction();
    config()->set('seo.sitemap.per_page', 2);

    $posts = Post::factory()->count(3)->sequence(
        ['updated_at' => '2026-11-01 09:00:00'],
        ['updated_at' => '2026-11-05 09:00:00'],
        ['updated_at' => '2026-11-10 09:00:00'],
    )->create();

    $response = $this->get('/sitemap.xml')->assertOk();

    expect($response->getContent())->toContain('<sitemapindex')
        ->and(sitemapShards($response->getContent()))->toBe([
            ['loc' => 'http://localhost/sitemap-1.xml', 'lastmod' => '2026-11-05T09:00:00+00:00'],
            ['loc' => 'http://localhost/sitemap-2.xml', 'lastmod' => '2026-11-10T09:00:00+00:00'],
        ]);

    expect(array_column(sitemapLocations($this->get('/sitemap-1.xml')->getContent()), 'loc'))->toBe([
        'http://localhost/posts/'.$posts[0]->slug,
        'http://localhost/posts/'.$posts[1]->slug,
    ]);

    expect(array_column(sitemapLocations($this->get('/sitemap-2.xml')->getContent()), 'loc'))->toBe([
        'http://localhost/posts/'.$posts[2]->slug,
    ]);
});

it('names no file for a page that has no shard', function () {
    $this->pretendProduction();
    config()->set('seo.sitemap.per_page', 2);

    Post::factory()->count(2)->create();

    $this->get('/sitemap-1.xml')->assertOk();
    $this->get('/sitemap-2.xml')->assertNotFound();
    $this->get('/sitemap-0.xml')->assertNotFound();
});

it('answers the index with an empty set when nothing is indexable', function () {
    $this->pretendProduction();

    Post::factory()->draft()->create();

    $response = $this->get('/sitemap.xml')->assertOk();

    expect($response->getContent())->toContain('<urlset')->not->toContain('<sitemapindex')
        ->and(sitemapLocations($response->getContent()))->toBe([]);
});

it('answers from the cache until the host forgets the list', function () {
    $this->pretendProduction();

    $first = Post::factory()->create();
    $this->get('/sitemap-1.xml')->assertOk();

    $second = Post::factory()->create();

    expect(array_column(sitemapLocations($this->get('/sitemap-1.xml')->getContent()), 'loc'))
        ->toBe(['http://localhost/posts/'.$first->slug]);

    Cache::forget(app(SitemapBuilder::class)->cacheKey());

    expect(array_column(sitemapLocations($this->get('/sitemap-1.xml')->getContent()), 'loc'))
        ->toBe([
            'http://localhost/posts/'.$first->slug,
            'http://localhost/posts/'.$second->slug,
        ]);
});

it('names each page once across subjects and reads the whole table when a subject cannot narrow it', function () {
    $this->pretendProduction();

    config()->set('seo.sitemap.subjects', [
        Post::class,
        MirroredPost::class,
        ArchivePost::class,
        stdClass::class,
        User::class,
    ]);

    $published = Post::factory()->create();
    Post::factory()->draft()->create();
    Post::factory()->unlisted()->create();

    $locations = sitemapLocations($this->get('/sitemap-1.xml')->getContent());

    expect(array_column($locations, 'loc'))->toBe([
        'http://localhost/posts/'.$published->slug,
        'http://localhost/archive/'.$published->slug,
    ]);
});

it('escapes addresses in the xml it writes', function () {
    $this->pretendProduction();

    Post::factory()->create(['slug' => 'a&b<c']);

    $locations = sitemapLocations($this->get('/sitemap-1.xml')->getContent());

    expect($locations[0]['loc'])->toBe('http://localhost/posts/a&b<c');
});
