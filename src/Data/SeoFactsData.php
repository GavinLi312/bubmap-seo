<?php

namespace Bubmap\Seo\Data;

use Spatie\LaravelData\Data;

/**
 * What one page is about, answered by the host model.
 *
 * The values are raw facts, untruncated and without the site suffix: cutting
 * to length and assembling the head is the package's job, not the model's.
 */
class SeoFactsData extends Data
{
    /**
     * @param  array<int, BreadcrumbItemData>  $breadcrumbs
     * @param  array<string, mixed>  $facts
     */
    public function __construct(
        public string $title,
        public ?string $description = null,
        public ?string $image = null,
        public string $type = 'website',
        public array $breadcrumbs = [],
        public array $facts = [],
        public ?string $dateModified = null,
        public bool $indexable = true,
    ) {}
}
