<?php

namespace Bubmap\Seo\Http\Controllers;

use Bubmap\Seo\Sitemap\SitemapBuilder;
use Bubmap\Seo\Sitemap\SitemapUrl;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * The two files a crawler asks for: the index and the shards it lists.
 *
 * Nothing here decides what belongs in the sitemap -- `SitemapBuilder` reads
 * the same facts the page head does -- so this controller only writes XML
 * and answers the page number it was given.
 */
class SitemapController extends Controller
{
    private const NAMESPACE = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    public function __construct(private readonly SitemapBuilder $builder) {}

    /**
     * The index of shards, or an empty set while there is nothing to publish.
     *
     * An index with no entries is not a valid sitemap, so a site (or an
     * environment) with no indexable page answers with an empty URL set
     * instead: valid XML, no URL, nothing for a crawler to follow.
     */
    public function index(): Response
    {
        $shards = $this->builder->shards();

        if ($shards === []) {
            return $this->respond($this->urlset([]));
        }

        $entries = [];

        foreach ($shards as $index => $urls) {
            $entries[] = new SitemapUrl(
                loc: route('seo.sitemap.page', ['page' => $index + 1]),
                lastmod: $this->newest($urls),
            );
        }

        return $this->respond($this->sitemapIndex($entries));
    }

    /**
     * One shard. A page number past the last one names no file.
     */
    public function page(int $page): Response
    {
        $urls = $this->builder->shard($page);

        abort_if($urls === null, 404);

        return $this->respond($this->urlset($urls));
    }

    private function respond(string $body): Response
    {
        return response('<?xml version="1.0" encoding="UTF-8"?>'."\n".$body, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }

    /**
     * @param  list<SitemapUrl>  $urls
     */
    private function urlset(array $urls): string
    {
        $rows = '';

        foreach ($urls as $url) {
            $rows .= '<url><loc>'.$this->escape($url->loc).'</loc>';

            if ($url->lastmod !== null) {
                $rows .= '<lastmod>'.$this->escape($url->lastmod).'</lastmod>';
            }

            $rows .= '</url>'."\n";
        }

        return '<urlset xmlns="'.self::NAMESPACE.'">'."\n".$rows.'</urlset>'."\n";
    }

    /**
     * @param  list<SitemapUrl>  $entries
     */
    private function sitemapIndex(array $entries): string
    {
        $rows = '';

        foreach ($entries as $entry) {
            $rows .= '<sitemap><loc>'.$this->escape($entry->loc).'</loc>';

            if ($entry->lastmod !== null) {
                $rows .= '<lastmod>'.$this->escape($entry->lastmod).'</lastmod>';
            }

            $rows .= '</sitemap>'."\n";
        }

        return '<sitemapindex xmlns="'.self::NAMESPACE.'">'."\n".$rows.'</sitemapindex>'."\n";
    }

    /**
     * The newest change in a shard, which is when that file last changed.
     *
     * @param  list<SitemapUrl>  $urls
     */
    private function newest(array $urls): ?string
    {
        $dates = array_filter(array_map(static fn (SitemapUrl $url): ?string => $url->lastmod, $urls));

        return $dates === [] ? null : max($dates);
    }

    /**
     * XML needs five characters escaped, not the four HTML leaves alone.
     */
    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
