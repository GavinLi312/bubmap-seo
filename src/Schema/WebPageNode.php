<?php

namespace Bubmap\Seo\Schema;

use Bubmap\Seo\Data\SeoFactsData;

/**
 * A page of the site itself, as a crawler reads it.
 *
 * A legal page is not a place: declaring a `CivicStructure` would claim an
 * address and opening hours the page does not have. What it is instead is one
 * page of a site, so the node names the page, links back to the site it belongs
 * to, and says when its words last changed.
 */
final class WebPageNode
{
    public function __construct(
        private readonly SeoFactsData $facts,
        private readonly string $url,
    ) {}

    /**
     * Whether the record is a page of the site rather than a record on it.
     *
     * The host model answers this in its own facts: a place names itself, a
     * page names the slug it is served on. Reading it from the facts keeps the
     * graph deciding from what the record said rather than from its class.
     */
    public static function supports(SeoFactsData $facts): bool
    {
        return filled($facts->facts['page'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            '@type' => 'WebPage',
            '@id' => $this->url.'#webpage',
            'name' => $this->facts->title,
            // A description the page never wrote is left out rather than
            // written empty, which would claim the page has no summary.
            'description' => $this->facts->description,
            'url' => $this->url,
            // Every page of a site is part of it, and the site node already
            // holds the name a crawler would otherwise have to guess.
            'isPartOf' => ['@id' => url('/').'#website'],
            'dateModified' => $this->facts->dateModified,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
