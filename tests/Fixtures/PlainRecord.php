<?php

namespace Bubmap\Seo\Tests\Fixtures;

use Bubmap\Seo\Contracts\ProvidesSeoFacts;
use Bubmap\Seo\Data\SeoFactsData;

/**
 * A subject that answers the facts contract without being an Eloquent model.
 *
 * The head accepts it, but there is no row it could hold an override in, so it
 * exercises the branch that skips the override layer entirely.
 */
final class PlainRecord implements ProvidesSeoFacts
{
    public function __construct(
        private readonly string $title,
        private readonly ?string $description = null,
    ) {}

    public function seoUrl(): string
    {
        return url('/plain');
    }

    public function seoFacts(): ?SeoFactsData
    {
        return new SeoFactsData(
            title: $this->title,
            description: $this->description,
        );
    }
}
