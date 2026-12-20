<?php

namespace Bubmap\Seo\Schema;

use Bubmap\Seo\Contracts\JsonLdNode;
use Bubmap\Seo\Data\SeoFactsData;

/**
 * The graph one page declares, encoded for its script tag.
 *
 * Which nodes a page gets: a page that may be indexed says what the site is, a
 * page that describes itself says what it is, a record node the host registered
 * is added when it applies, and a trail is added when the host composed one. A
 * page that declines indexing declares nothing — a filtered listing and a
 * half-filled record are the two rows that rule exists for.
 *
 * The encoding happens here rather than in the renderer because `JSON_HEX_TAG`
 * is what keeps a record's own text, such as a name carrying a closing script
 * tag, from ending the element. It runs once, so no caller may encode the graph
 * again.
 */
final class JsonLdGraph
{
    private const CONTEXT = 'https://schema.org';

    /**
     * The graph as the text of one `<script type="application/ld+json">`.
     *
     * Null when the page composes no node, which the head reads as "draw no
     * script at all": an empty graph is a node with no type to a crawler.
     */
    public static function for(SeoFactsData $facts, string $url): ?string
    {
        $nodes = [];

        if ($facts->indexable) {
            $nodes[] = (new WebSiteNode)->toArray();
        }

        // A page of the site answers for itself: a record node the host
        // registered answers for the record it describes.
        if (WebPageNode::supports($facts)) {
            $nodes[] = (new WebPageNode($facts, $url))->toArray();
        }

        // A record that names a place, an address and a category of its own is
        // described as one, so crawlers read its address, geo and opening hours
        // from the same facts the page shows.
        if (CivicStructureNode::supports($facts)) {
            $nodes[] = (new CivicStructureNode($facts, $url))->toArray();
        }

        foreach (self::hostNodes($facts, $url) as $node) {
            $nodes[] = $node;
        }

        if ($facts->breadcrumbs !== []) {
            $nodes[] = (new BreadcrumbListNode($facts->breadcrumbs, $url))->toArray();
        }

        if ($nodes === []) {
            return null;
        }

        $encoded = json_encode(
            [
                '@context' => self::CONTEXT,
                '@graph' => $nodes,
            ],
            // An ampersand or an angle bracket arrives from a record rather than
            // from this code, and a slash belongs in a URL, so the flags say
            // which text is code and which is not. Text that arrived in an
            // encoding the site cannot write would fail the whole graph, so a
            // replacement character stands in for it instead of a broken tag.
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        return is_string($encoded) ? $encoded : null;
    }

    /**
     * The nodes the host registered under `seo.schema.nodes`.
     *
     * Each class names when it applies through `supports()`, so a record type
     * the package does not know about still describes itself in the graph. A
     * class that does not answer the contract, or that declines this record,
     * adds nothing.
     *
     * @return list<array<string, mixed>>
     */
    private static function hostNodes(SeoFactsData $facts, string $url): array
    {
        $nodes = [];

        foreach ((array) config('seo.schema.nodes', []) as $class) {
            if (! is_string($class) || ! is_subclass_of($class, JsonLdNode::class)) {
                continue;
            }

            if (! $class::supports($facts)) {
                continue;
            }

            $nodes[] = (new $class($facts, $url))->toArray();
        }

        return $nodes;
    }
}
