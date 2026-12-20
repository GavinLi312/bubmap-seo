<?php

namespace Bubmap\Seo\Data;

use Spatie\LaravelData\Data;

/**
 * The resolved head of one page.
 *
 * The builder answers every field before this object exists, so the renderer
 * only copies values into tags: no lookup, no fallback, no trimming happens
 * while markup is written. `title` and `description` are already cut to the
 * configured limits and do not carry the site suffix, which the layout adds.
 */
class SeoData extends Data
{
    /**
     * @param  array<int, BreadcrumbItemData>  $breadcrumbs
     */
    public function __construct(
        public string $title,
        public ?string $description,
        public ?string $canonical,
        public string $robots,
        public ?string $image,
        public string $type = 'website',
        public ?string $ogTitle = null,
        public ?string $ogDescription = null,
        public string $twitterCard = 'summary_large_image',
        public array $breadcrumbs = [],
        // The graph already encoded for its script tag, or null when the page
        // composes none. Encoding belongs to the server because `JSON_HEX_TAG`
        // is what makes a record's own text safe inside a script element.
        public ?string $jsonLd = null,
        // Which model-less page this head was built for; null when the page
        // belongs to a model, whose URL already identifies it.
        public ?string $page = null,
    ) {}
}
