<?php

namespace Bubmap\Seo\Contracts;

use Bubmap\Seo\Data\SeoFactsData;

/**
 * A JSON-LD node the host adds to the graph a page declares.
 *
 * The package ships the nodes every site needs; a record type of the host's
 * own describes itself by answering this contract and being listed under
 * `seo.schema.nodes` in the host's `config/seo.php`.
 */
interface JsonLdNode
{
    /**
     * Whether this node applies to the facts the page composed.
     */
    public static function supports(SeoFactsData $facts): bool;

    public function __construct(SeoFactsData $facts, string $url);

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
