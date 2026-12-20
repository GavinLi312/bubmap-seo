<?php

namespace Bubmap\Seo\Data;

use Spatie\LaravelData\Data;

/**
 * One step in the trail above a page.
 *
 * The last step is the page itself and carries no URL: a link to the page the
 * visitor is already on is noise for them and a self-reference for a crawler.
 * The JSON-LD node maps `label` to `name` and drops the link when it is null.
 */
class BreadcrumbItemData extends Data
{
    public function __construct(
        public string $label,
        public ?string $url = null,
    ) {}
}
