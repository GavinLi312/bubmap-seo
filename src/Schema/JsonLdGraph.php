<?php

namespace Bubmap\Seo\Schema;

use Bubmap\Seo\Data\SeoFactsData;

/**
 * The graph one page declares, encoded for its script tag.
 *
 * Which nodes a page gets follows `SEO.md` §7: a page that may be indexed says
 * what the site is, a record that identifies itself says what it is, and a
 * trail is added when the host composed one. A page that declines indexing
 * declares nothing — the filtered homepage and the half-filled record are the
 * two rows that rule exists for.
 *
 * The encoding happens here rather than in the renderer because `JSON_HEX_TAG`
 * is what keeps a record's own text, such as a place name carrying a closing
 * script tag, from ending the element. It runs once, so no caller may encode
 * the graph again.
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

        // A page of the site answers for itself instead of for a place: the
        // two nodes are exclusive, because a record is either a room a parent
        // visits or a page that describes the site.
        if (WebPageNode::supports($facts)) {
            $nodes[] = (new WebPageNode($facts, $url))->toArray();
        }

        if (CivicStructureNode::supports($facts)) {
            $nodes[] = (new CivicStructureNode($facts, $url))->toArray();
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
}
