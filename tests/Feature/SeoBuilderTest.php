<?php

use Bubmap\Seo\Builders\SeoBuilder;
use Bubmap\Seo\Data\BreadcrumbItemData;
use Bubmap\Seo\Data\SeoFactsData;
use Bubmap\Seo\Models\SeoMeta;
use Bubmap\Seo\Tests\Fixtures\PlainRecord;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Workbench\App\Models\Post;

it('resolves a post head from the facts the model derives', function () {
    $post = Post::factory()->create([
        'title' => 'Post One',
        'slug' => 'post-one',
        'excerpt' => 'Short summary',
        'cover_url' => 'https://cdn.example.com/cover.jpg',
    ]);

    $seo = app(SeoBuilder::class)->for($post);

    expect($seo->title)->toBe('Post One')
        ->and($seo->description)->toBe('Short summary')
        ->and($seo->canonical)->toBe('http://localhost/posts/post-one')
        ->and($seo->type)->toBe('article')
        ->and($seo->image)->toBe('https://cdn.example.com/cover.jpg')
        ->and($seo->breadcrumbs)->toHaveCount(3)
        ->and($seo->jsonLd)->not->toBeNull();
});

it('lets an editor row outrank the facts the model derives', function () {
    $post = Post::factory()->create([
        'title' => 'Fact title',
        'excerpt' => 'Fact description',
    ]);

    SeoMeta::factory()->for($post, 'seoable')->create([
        'title' => 'Pinned title',
        'description' => 'Pinned description',
        'canonical_url' => 'https://example.com/canonical',
        'og_title' => 'Pinned OG title',
        'og_description' => 'Pinned OG description',
    ]);

    $post->unsetRelation('seoMeta');

    $seo = app(SeoBuilder::class)->for($post);

    expect($seo->title)->toBe('Pinned title')
        ->and($seo->description)->toBe('Pinned description')
        ->and($seo->canonical)->toBe('https://example.com/canonical')
        ->and($seo->ogTitle)->toBe('Pinned OG title')
        ->and($seo->ogDescription)->toBe('Pinned OG description');
});

it('copies the page pair onto the social card until an editor writes a separate one', function () {
    $post = Post::factory()->create([
        'title' => 'Fact title',
        'excerpt' => 'Fact description',
    ]);

    $seo = app(SeoBuilder::class)->for($post);

    expect($seo->ogTitle)->toBe('Fact title')
        ->and($seo->ogDescription)->toBe('Fact description');
});

it('falls back to the application name when nothing names the page', function () {
    $post = Post::factory()->create(['title' => '']);

    expect(app(SeoBuilder::class)->for($post)->title)->toBe('Bubmap');
});

it('uses the configured site title before the application name', function () {
    config()->set('seo.defaults.title', 'Bubmap Australia');

    $post = Post::factory()->create(['title' => '']);

    expect(app(SeoBuilder::class)->for($post)->title)->toBe('Bubmap Australia');
});

it('draws a description only when the record or the site supplies one', function () {
    $post = Post::factory()->create(['excerpt' => null]);
    $builder = app(SeoBuilder::class);

    expect($builder->for($post)->description)->toBeNull();

    config()->set('seo.defaults.description', 'Site description');

    expect($builder->for($post)->description)->toBe('Site description');
});

it('cuts the title and the description to the configured limits', function () {
    config()->set('seo.limits', ['title' => 20, 'description' => 30]);

    $post = Post::factory()->create([
        'title' => 'A title that runs far past twenty characters',
        'excerpt' => 'This description is definitely far too long for the cap',
    ]);

    $seo = app(SeoBuilder::class)->for($post);

    expect($seo->title)->toBe('A title that runs…')
        ->and($seo->description)->toBe('This description is…')
        ->and($seo->ogTitle)->toBe('A title that runs…')
        ->and($seo->ogDescription)->toBe('This description is…');
});

it('falls back to the built-in caps when the host publishes no limits', function () {
    config()->set('seo.limits', []);

    $post = Post::factory()->create([
        'title' => 'A very long title that keeps going well past the fifty-one character mark',
        'excerpt' => trim(str_repeat('word ', 60)),
    ]);

    $seo = app(SeoBuilder::class)->for($post);

    expect($seo->title)->toEndWith('…')
        ->and(mb_strlen($seo->title))->toBeLessThanOrEqual(51)
        ->and($seo->description)->toEndWith('…')
        ->and(mb_strlen($seo->description))->toBeLessThanOrEqual(158);
});

it('makes a host supplied image path absolute', function () {
    $post = Post::factory()->create(['cover_url' => '/images/cover.jpg']);

    expect(app(SeoBuilder::class)->for($post)->image)
        ->toBe('http://localhost/images/cover.jpg');
});

it('falls back to the site default image and draws none when there is none', function () {
    $post = Post::factory()->create(['cover_url' => null]);
    $builder = app(SeoBuilder::class);

    expect($builder->for($post)->image)->toBeNull();

    config()->set('seo.defaults.image', '/images/site.png');

    expect($builder->for($post)->image)->toBe('http://localhost/images/site.png');
});

it('prefers the uploaded social card over the record image', function () {
    Storage::fake('public');

    $post = Post::factory()->create(['cover_url' => 'https://cdn.example.com/cover.jpg']);
    $meta = SeoMeta::factory()->for($post, 'seoable')->create();
    $meta->addMedia(UploadedFile::fake()->image('card.jpg', 1200, 630))->toMediaCollection('og_image');

    $post->unsetRelation('seoMeta');

    // The media library answers a path on a local disk while a social card
    // has to leave the page absolute.
    expect(app(SeoBuilder::class)->for($post)->image)
        ->toBe(url($meta->getFirstMediaUrl('og_image')));
});

it('keeps every page out of the index outside production', function () {
    $post = Post::factory()->create();
    SeoMeta::factory()->for($post, 'seoable')->create(['robots' => 'index,follow']);

    $post->unsetRelation('seoMeta');

    expect(app(SeoBuilder::class)->for($post)->robots)->toBe('noindex,follow');
});

it('lets the model facts decide robots in production', function () {
    $this->pretendProduction();

    $published = Post::factory()->create();
    $draft = Post::factory()->draft()->create();

    expect(app(SeoBuilder::class)->for($published)->robots)->toBe('index,follow')
        ->and(app(SeoBuilder::class)->for($draft)->robots)->toBe('noindex,follow');
});

it('lets an editor pin robots in production', function () {
    $this->pretendProduction();

    $post = Post::factory()->create();
    SeoMeta::factory()->for($post, 'seoable')->create(['robots' => 'noindex,nofollow']);
    $post->unsetRelation('seoMeta');

    $draft = Post::factory()->draft()->create();
    SeoMeta::factory()->for($draft, 'seoable')->create(['robots' => 'index,follow']);
    $draft->unsetRelation('seoMeta');

    expect(app(SeoBuilder::class)->for($post)->robots)->toBe('noindex,nofollow')
        ->and(app(SeoBuilder::class)->for($draft)->robots)->toBe('index,follow');
});

it('names no canonical for a page that declines indexing', function () {
    $post = Post::factory()->draft()->create();

    expect(app(SeoBuilder::class)->for($post)->canonical)->toBeNull();
});

it('never publishes a draft row', function () {
    $this->pretendProduction();

    $post = Post::factory()->create([
        'title' => 'Fact title',
        'excerpt' => 'Fact description',
    ]);

    SeoMeta::factory()->for($post, 'seoable')->create([
        'title' => 'Suggested title',
        'description' => 'Suggested description',
        'robots' => 'noindex,nofollow',
        'is_draft' => true,
    ]);

    $post->unsetRelation('seoMeta');

    $seo = app(SeoBuilder::class)->for($post);

    expect($seo->title)->toBe('Fact title')
        ->and($seo->description)->toBe('Fact description')
        ->and($seo->robots)->toBe('index,follow');
});

it('falls back to the site defaults when the record has no facts to give', function () {
    $this->pretendProduction();

    config()->set('seo.defaults.description', 'Site description');
    config()->set('seo.defaults.image', '/images/site.png');

    $post = Post::factory()->unlisted()->create(['title' => 'Hidden title']);

    $seo = app(SeoBuilder::class)->for($post);

    expect($seo->title)->toBe('Bubmap')
        ->and($seo->description)->toBe('Site description')
        ->and($seo->canonical)->toBeNull()
        ->and($seo->type)->toBe('website')
        ->and($seo->image)->toBe('http://localhost/images/site.png')
        ->and($seo->robots)->toBe('noindex,follow')
        ->and($seo->breadcrumbs)->toBe([])
        ->and($seo->jsonLd)->toBeNull();
});

it('uses the configured social card type and falls back when it is blank', function () {
    $post = Post::factory()->create();
    $builder = app(SeoBuilder::class);

    config()->set('seo.defaults.twitter_card', 'summary');

    expect($builder->for($post)->twitterCard)->toBe('summary');

    config()->set('seo.defaults.twitter_card', '');

    expect($builder->for($post)->twitterCard)->toBe('summary_large_image');
});

it('builds the head of a subject that is not an Eloquent model', function () {
    $seo = app(SeoBuilder::class)->for(new PlainRecord('Plain title', 'Plain description'));

    expect($seo->title)->toBe('Plain title')
        ->and($seo->description)->toBe('Plain description')
        ->and($seo->canonical)->toBe('http://localhost/plain')
        ->and($seo->type)->toBe('website');
});

it('builds the head of a page no model owns', function () {
    Route::get('/about', fn (SeoBuilder $seo) => $seo->page('about', new SeoFactsData(
        title: 'About Bubmap',
        description: 'Who we are.',
        breadcrumbs: [
            new BreadcrumbItemData('Home', url('/')),
            new BreadcrumbItemData('About'),
        ],
        facts: ['page' => 'about'],
    ))->toArray());

    $this->get('/about')
        ->assertOk()
        ->assertJson([
            'title' => 'About Bubmap',
            'description' => 'Who we are.',
            'canonical' => 'http://localhost/about',
            'type' => 'website',
            'twitterCard' => 'summary_large_image',
            'page' => 'about',
        ]);
});

it('answers whether the sitemap may name a subject', function () {
    $published = Post::factory()->create();
    $draft = Post::factory()->draft()->create();
    $unlisted = Post::factory()->unlisted()->create();
    $builder = app(SeoBuilder::class);

    expect($builder->indexable($published))->toBeFalse();

    $this->pretendProduction();

    expect($builder->indexable($published))->toBeTrue()
        ->and($builder->indexable($draft))->toBeFalse()
        ->and($builder->indexable($unlisted))->toBeFalse();
});

it('reads pinned robots when answering indexability', function () {
    $this->pretendProduction();

    $builder = app(SeoBuilder::class);

    $pinned = Post::factory()->create();
    SeoMeta::factory()->for($pinned, 'seoable')->create(['robots' => 'noindex,nofollow']);
    $pinned->unsetRelation('seoMeta');

    $suggested = Post::factory()->create();
    SeoMeta::factory()->for($suggested, 'seoable')->create([
        'robots' => 'noindex,nofollow',
        'is_draft' => true,
    ]);
    $suggested->unsetRelation('seoMeta');

    expect($builder->indexable($pinned))->toBeFalse()
        ->and($builder->indexable($suggested))->toBeTrue();
});
