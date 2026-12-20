<?php

namespace Bubmap\Seo\Contracts;

use Bubmap\Seo\Data\SeoFactsData;

/**
 * The only thing the package asks a host model for.
 *
 * The package owns the fallback chain, the robots rules and the markup; the
 * model only answers what this page is about. A null result means "this page
 * should not be indexed".
 */
interface ProvidesSeoFacts
{
    /**
     * The canonical URL of the page this record is published on.
     */
    public function seoUrl(): string;

    /**
     * The facts a page head can be assembled from, or null when the record is
     * not meant to be indexed at all.
     */
    public function seoFacts(): ?SeoFactsData;
}
