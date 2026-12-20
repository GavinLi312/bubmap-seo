<?php

use Bubmap\Seo\Builders\SeoBuilder;
use Bubmap\Seo\Models\SeoMeta;
use Bubmap\Seo\Support\SeoSubjectRegistry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Workbench\App\Models\Post;

it('reads one subject\'s state as the panel sees it', function () {
    $post = Post::factory()->create([
        'title' => 'Post One',
        'slug' => 'post-one',
        'excerpt' => 'Short summary',
        'cover_url' => 'https://cdn.example.com/cover.jpg',
    ]);

    $state = app(SeoBuilder::class)->state($post);

    expect($state->subject)->toBe('post')
        ->and($state->id)->toBe($post->id)
        ->and($state->isDraft)->toBeFalse()
        ->and($state->ogImage)->toBeNull()
        ->and($state->image)->toBe('https://cdn.example.com/cover.jpg')
        ->and($state->override)->toBe([
            'title' => null,
            'description' => null,
            'og_title' => null,
            'og_description' => null,
            'canonical_url' => null,
            'robots' => null,
        ])
        ->and($state->effective)->toBe([
            'title' => 'Post One',
            'description' => 'Short summary',
            'og_title' => 'Post One',
            'og_description' => 'Short summary',
            'canonical_url' => 'http://localhost/posts/post-one',
            'robots' => 'index,follow',
        ])
        ->and($state->sources)->toBe([
            'title' => 'derived',
            'description' => 'derived',
            'og_title' => 'derived',
            'og_description' => 'derived',
            'canonical_url' => 'derived',
            'robots' => 'derived',
        ]);
});

it('previews the production chain even outside production', function () {
    $post = Post::factory()->create();

    expect(app(SeoBuilder::class)->state($post)->effective['robots'])->toBe('index,follow')
        ->and(app(SeoBuilder::class)->for($post)->robots)->toBe('noindex,follow');
});

it('keeps the site default out of the panel\'s derived values', function () {
    config()->set('seo.defaults.description', 'Site description');

    $post = Post::factory()->create(['excerpt' => null]);

    $state = app(SeoBuilder::class)->state($post);

    expect($state->derived['description'])->toBeNull()
        ->and($state->effective['description'])->toBe('Site description')
        ->and($state->sources['description'])->toBe('default');
});

it('labels every value with the layer it came from', function () {
    $post = Post::factory()->create([
        'title' => 'Fact title',
        'excerpt' => 'Fact description',
    ]);

    SeoMeta::factory()->for($post, 'seoable')->create([
        'title' => 'Pinned title',
        'description' => null,
        'og_description' => 'Pinned OG description',
        'robots' => 'noindex,nofollow',
    ]);

    $post->unsetRelation('seoMeta');

    $state = app(SeoBuilder::class)->state($post);

    expect($state->override['title'])->toBe('Pinned title')
        ->and($state->override['description'])->toBeNull()
        ->and($state->effective['title'])->toBe('Pinned title')
        ->and($state->effective['description'])->toBe('Fact description')
        ->and($state->effective['og_title'])->toBe('Pinned title')
        ->and($state->effective['og_description'])->toBe('Pinned OG description')
        ->and($state->effective['robots'])->toBe('noindex,nofollow')
        ->and($state->sources)->toBe([
            'title' => 'override',
            'description' => 'derived',
            'og_title' => 'override',
            'og_description' => 'override',
            'canonical_url' => 'derived',
            'robots' => 'override',
        ]);
});

it('keeps the source a copied social card inherits', function () {
    $post = Post::factory()->create();

    $state = app(SeoBuilder::class)->state($post);

    expect($state->sources['og_title'])->toBe($state->sources['title'])
        ->and($state->sources['og_description'])->toBe($state->sources['description']);
});

it('shows the uploaded social card as both the pinned and the effective image', function () {
    Storage::fake('public');

    $post = Post::factory()->create(['cover_url' => 'https://cdn.example.com/cover.jpg']);
    $meta = SeoMeta::factory()->for($post, 'seoable')->create();
    $meta->addMedia(UploadedFile::fake()->image('card.jpg', 1200, 630))->toMediaCollection('og_image');

    $post->unsetRelation('seoMeta');

    $state = app(SeoBuilder::class)->state($post);

    expect($state->ogImage)->toBe($meta->getFirstMediaUrl('og_image'))
        ->and($state->image)->toBe(url($meta->getFirstMediaUrl('og_image')));
});

it('offers a draft to the form without letting it answer the preview', function () {
    $post = Post::factory()->create([
        'title' => 'Fact title',
        'excerpt' => 'Fact description',
    ]);

    SeoMeta::factory()->for($post, 'seoable')->create([
        'title' => 'Suggested title',
        'description' => 'Suggested description',
        'is_draft' => true,
    ]);

    $post->unsetRelation('seoMeta');

    $state = app(SeoBuilder::class)->state($post);

    expect($state->isDraft)->toBeTrue()
        ->and($state->override['title'])->toBe('Suggested title')
        ->and($state->override['description'])->toBe('Suggested description')
        ->and($state->effective['title'])->toBe('Fact title')
        ->and($state->sources['title'])->toBe('derived');
});

it('drafts only the fields the record itself answers', function () {
    config()->set('seo.defaults.description', 'Site description');

    $builder = app(SeoBuilder::class);

    $full = Post::factory()->create([
        'title' => 'Fact title',
        'excerpt' => 'Fact description',
    ]);

    $partial = Post::factory()->create([
        'title' => 'Fact title',
        'excerpt' => null,
    ]);

    expect($builder->draft($full))->toBe([
        'title' => 'Fact title',
        'description' => 'Fact description',
    ]);

    expect($builder->draft($partial))->toBe([
        'title' => 'Fact title',
    ]);
});

it('drafts nothing when the record says nothing about itself', function () {
    $post = Post::factory()->create(['title' => '', 'excerpt' => null]);

    expect(app(SeoBuilder::class)->draft($post))->toBe([]);
});

it('labels a subject that was never registered by its class name', function () {
    config()->set('seo.subjects', []);
    app(SeoSubjectRegistry::class)->refresh();

    $post = Post::factory()->create();

    expect(app(SeoBuilder::class)->state($post)->subject)->toBe(Post::class);
});
