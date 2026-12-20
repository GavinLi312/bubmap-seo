<?php

use Bubmap\Seo\Models\SeoMeta;
use Bubmap\Seo\Support\SeoSubjectRegistry;
use Bubmap\Seo\Tests\Fixtures\ArchivePost;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;

function seoAdminUrl(string $subject, int $id): string
{
    return route('admin.api.seo.show', ['subject' => $subject, 'id' => $id]);
}

function allowSeoManagement(): void
{
    Gate::define((string) config('seo.permissions.manage'), fn () => true);
}

/*
 * The resource answers inside the framework's default `data` wrapper, so
 * every path below is read through it.
 */

it('turns a guest away from the admin endpoints', function () {
    $post = Post::factory()->create();
    $url = seoAdminUrl('post', $post->id);

    $this->getJson($url)->assertUnauthorized();
    $this->putJson($url, [])->assertUnauthorized();
});

it('turns a signed in account without the permission away', function () {
    $post = Post::factory()->create();
    $url = seoAdminUrl('post', $post->id);

    $this->actingAs(new User);

    $this->getJson($url)->assertForbidden();
    $this->putJson($url, [])->assertForbidden();
});

it('reads the override state for an editor who may manage seo', function () {
    allowSeoManagement();

    $post = Post::factory()->create([
        'title' => 'Post One',
        'slug' => 'post-one',
        'excerpt' => 'Short summary',
    ]);

    $this->actingAs(new User)
        ->getJson(seoAdminUrl('post', $post->id))
        ->assertOk()
        ->assertJsonPath('data.subject', 'post')
        ->assertJsonPath('data.id', $post->id)
        ->assertJsonPath('data.override.title', null)
        ->assertJsonPath('data.derived.title', 'Post One')
        ->assertJsonPath('data.effective.title', 'Post One')
        ->assertJsonPath('data.effective.canonical_url', 'http://localhost/posts/post-one')
        ->assertJsonPath('data.effective.robots', 'index,follow')
        ->assertJsonPath('data.sources.title', 'derived')
        ->assertJsonPath('data.draft', false)
        ->assertJsonPath('data.image', null)
        ->assertJsonPath('data.og_image', null);
});

it('reads the permission it gates on from config', function () {
    config()->set('seo.permissions.manage', 'seo-admin');
    Gate::define('seo-admin', fn () => true);

    $post = Post::factory()->create();

    $this->actingAs(new User)
        ->getJson(seoAdminUrl('post', $post->id))
        ->assertOk();
});

it('answers 404 for a subject it does not know', function () {
    allowSeoManagement();

    $this->actingAs(new User)
        ->getJson(seoAdminUrl('missing', 1))
        ->assertNotFound();
});

it('answers 404 for a record that does not exist', function () {
    allowSeoManagement();

    $this->actingAs(new User)
        ->getJson(seoAdminUrl('post', 999))
        ->assertNotFound();
});

it('answers 404 for a subject that carries no override relation', function () {
    allowSeoManagement();

    config()->set('seo.subjects', [
        'post' => Post::class,
        'archive' => ArchivePost::class,
    ]);
    app(SeoSubjectRegistry::class)->refresh();

    $post = Post::factory()->create();

    $this->actingAs(new User)
        ->getJson(seoAdminUrl('archive', $post->id))
        ->assertNotFound();
});

it('pins the values an editor writes', function () {
    allowSeoManagement();

    $post = Post::factory()->create([
        'title' => 'Fact title',
        'excerpt' => 'Fact description',
    ]);

    $this->actingAs(new User)
        ->putJson(seoAdminUrl('post', $post->id), [
            'title' => 'Pinned title',
            'description' => 'Pinned description',
            'robots' => 'noindex,follow',
        ])
        ->assertOk()
        ->assertJsonPath('data.override.title', 'Pinned title')
        ->assertJsonPath('data.override.description', 'Pinned description')
        ->assertJsonPath('data.override.robots', 'noindex,follow')
        ->assertJsonPath('data.effective.title', 'Pinned title')
        ->assertJsonPath('data.effective.robots', 'noindex,follow')
        ->assertJsonPath('data.sources.title', 'override')
        ->assertJsonPath('data.sources.robots', 'override');

    expect(SeoMeta::query()->count())->toBe(1);
});

it('leaves the fields the panel did not send as they are', function () {
    allowSeoManagement();

    $post = Post::factory()->create();

    SeoMeta::factory()->for($post, 'seoable')->create([
        'title' => 'Pinned title',
        'description' => 'Pinned description',
    ]);

    $this->actingAs(new User)
        ->putJson(seoAdminUrl('post', $post->id), ['title' => 'New title'])
        ->assertOk()
        ->assertJsonPath('data.override.title', 'New title')
        ->assertJsonPath('data.override.description', 'Pinned description');
});

it('clears a value with a blank cell and drops the row once it holds nothing', function () {
    allowSeoManagement();

    $post = Post::factory()->create([
        'title' => 'Fact title',
        'excerpt' => 'Fact description',
    ]);

    SeoMeta::factory()->for($post, 'seoable')->create([
        'title' => 'Pinned title',
        'description' => null,
    ]);

    $this->actingAs(new User)
        ->putJson(seoAdminUrl('post', $post->id), ['title' => ''])
        ->assertOk()
        ->assertJsonPath('data.override.title', null)
        ->assertJsonPath('data.effective.title', 'Fact title')
        ->assertJsonPath('data.sources.title', 'derived');

    expect(SeoMeta::query()->count())->toBe(0);
});

it('writes no row when every cell is blank and no image arrives', function () {
    allowSeoManagement();

    $post = Post::factory()->create();

    $this->actingAs(new User)
        ->putJson(seoAdminUrl('post', $post->id), [
            'title' => '',
            'description' => null,
        ])
        ->assertOk()
        ->assertJsonPath('data.override.title', null);

    expect(SeoMeta::query()->count())->toBe(0);
});

it('confirms a draft row when an editor saves it', function () {
    allowSeoManagement();

    $post = Post::factory()->create();

    $meta = SeoMeta::factory()->for($post, 'seoable')->create([
        'title' => 'Suggested title',
        'description' => 'Suggested description',
        'is_draft' => true,
    ]);

    $this->actingAs(new User)
        ->putJson(seoAdminUrl('post', $post->id), ['title' => 'Confirmed title'])
        ->assertOk()
        ->assertJsonPath('data.draft', false)
        ->assertJsonPath('data.override.title', 'Confirmed title')
        ->assertJsonPath('data.effective.title', 'Confirmed title')
        ->assertJsonPath('data.sources.title', 'override');

    expect($meta->fresh()->is_draft)->toBeFalse();
});

it('rejects an invalid override', function (array $payload, string $field) {
    allowSeoManagement();

    $post = Post::factory()->create();

    $this->actingAs(new User)
        ->putJson(seoAdminUrl('post', $post->id), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(SeoMeta::query()->count())->toBe(0);
})->with([
    'robots outside the configured list' => [['robots' => 'index,archive'], 'robots'],
    'title past its cap' => [['title' => str_repeat('a', 71)], 'title'],
    'description past its cap' => [['description' => str_repeat('a', 321)], 'description'],
    'og title past its cap' => [['og_title' => str_repeat('a', 71)], 'og_title'],
    'og description past its cap' => [['og_description' => str_repeat('a', 321)], 'og_description'],
    'canonical that is not a url' => [['canonical_url' => 'not-a-url'], 'canonical_url'],
]);

it('uploads, replaces and removes the social card', function () {
    Storage::fake('public');
    allowSeoManagement();

    $post = Post::factory()->create();
    $url = seoAdminUrl('post', $post->id);
    $accept = ['Accept' => 'application/json'];

    $first = $this->actingAs(new User)->put($url, [
        'title' => 'With a card',
        'og_image' => UploadedFile::fake()->image('card.jpg', 1200, 630),
    ], $accept)->assertOk();

    $meta = SeoMeta::query()->firstOrFail();

    expect($meta->getMedia('og_image'))->toHaveCount(1)
        ->and($first->json('data.og_image'))->not->toBeNull();

    $this->actingAs(new User)->put($url, [
        'title' => 'With a card',
        'og_image' => UploadedFile::fake()->image('card-2.jpg', 1200, 630),
    ], $accept)->assertOk();

    expect($meta->fresh()->getMedia('og_image'))->toHaveCount(1)
        ->and($meta->fresh()->getFirstMedia('og_image')->file_name)->toBe('card-2.jpg');

    $this->actingAs(new User)->put($url, [
        'title' => '',
        'remove_og_image' => true,
    ], $accept)
        ->assertOk()
        ->assertJsonPath('data.override.title', null)
        ->assertJsonPath('data.og_image', null);

    expect(SeoMeta::query()->count())->toBe(0);
});

it('rejects a social card that is not an image', function () {
    Storage::fake('public');
    allowSeoManagement();

    $post = Post::factory()->create();

    $this->actingAs(new User)
        ->put(seoAdminUrl('post', $post->id), [
            'title' => 'With a card',
            'og_image' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('og_image');

    expect(SeoMeta::query()->count())->toBe(0);
});
