<?php

namespace Bubmap\Seo\Sitemap;

use Spatie\LaravelData\Data;

/**
 * One entry of a sitemap: where a page lives and when it last changed.
 *
 * The pair is all the package publishes. Change frequency and priority are
 * deliberately absent, because search engines ignore both.
 */
class SitemapUrl extends Data
{
    public function __construct(
        public string $loc,
        public ?string $lastmod = null,
    ) {}
}
