<?php

use Bubmap\Seo\Support\SeoSubjectRegistry;
use Workbench\App\Models\Post;

it('keeps only the entries that name a model', function () {
    config()->set('seo.subjects', [
        'post' => Post::class,
        'junk' => stdClass::class,
        'number' => 123,
        Post::class,
    ]);

    $registry = app(SeoSubjectRegistry::class);

    expect($registry->all())->toBe(['post' => Post::class]);
});

it('answers the class for an alias and the alias for a class', function () {
    $registry = app(SeoSubjectRegistry::class);

    expect($registry->classFor('post'))->toBe(Post::class)
        ->and($registry->classFor('missing'))->toBeNull()
        ->and($registry->aliasFor(Post::class))->toBe('post')
        ->and($registry->aliasFor(new Post))->toBe('post')
        ->and($registry->aliasFor(stdClass::class))->toBeNull();
});

it('keeps answering from the config it first saw until refreshed', function () {
    $registry = app(SeoSubjectRegistry::class);

    expect($registry->classFor('post'))->toBe(Post::class);

    config()->set('seo.subjects', ['page' => Post::class]);

    expect($registry->classFor('post'))->toBe(Post::class);

    $registry->refresh();

    expect($registry->classFor('post'))->toBeNull()
        ->and($registry->classFor('page'))->toBe(Post::class);
});
