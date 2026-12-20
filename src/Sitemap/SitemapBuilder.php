<?php

namespace Bubmap\Seo\Sitemap;

use Bubmap\Seo\Builders\SeoBuilder;
use Bubmap\Seo\Contracts\ProvidesSeoFacts;
use Bubmap\Seo\Contracts\ProvidesSitemapQuery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * The list of pages a crawler may index, and how it is sharded.
 *
 * The list is built from the subjects the host declares, and each row answers
 * for itself: the same answer the page head gives decides whether its URL
 * belongs here. Nothing is cached outside production, so a beta site never
 * hands a crawler a set of URLs it also asks not to index.
 */
class SitemapBuilder
{
    /**
     * The head's own reading of a record, so this file cannot reach a
     * different verdict about the same page.
     */
    public function __construct(private readonly SeoBuilder $seo) {}

    /**
     * How many rows are read before their facts are asked.
     *
     * Small enough to keep a batch's eager loads in memory, large enough that
     * a library of thousands is walked in a handful of queries per relation.
     */
    private const CHUNK = 100;

    /**
     * The cached key is one list rather than one per shard: the index has to
     * know how many shards there are, and two keys built a moment apart would
     * disagree about the count they describe.
     */
    private const CACHE_KEY = 'seo:sitemap:urls';

    /**
     * Every indexable URL, in the order the subject's own query returned it.
     *
     * Shards are slices of this one list rather than separate reads, so the
     * count the index names and the URLs its shards carry cannot disagree.
     *
     * @return list<SitemapUrl>
     */
    public function urls(): array
    {
        if (! app()->isProduction()) {
            return [];
        }

        /** @var list<array{loc: string, lastmod: string|null}> $rows */
        $rows = Cache::remember($this->cacheKey(), $this->ttl(), fn (): array => $this->collect());

        return array_map(static fn (array $row): SitemapUrl => SitemapUrl::from($row), $rows);
    }

    /**
     * The shards, in page order, so the index can list them.
     *
     * @return list<list<SitemapUrl>>
     */
    public function shards(): array
    {
        return array_chunk($this->urls(), $this->perPage());
    }

    /**
     * One shard, or null when the page number names no shard at all.
     *
     * @return list<SitemapUrl>|null
     */
    public function shard(int $page): ?array
    {
        if ($page < 1) {
            return null;
        }

        return $this->shards()[$page - 1] ?? null;
    }

    /**
     * How many URLs one shard holds.
     */
    public function perPage(): int
    {
        return max(1, (int) config('seo.sitemap.per_page', 5000));
    }

    /**
     * The key the built list is cached under, exposed so a host can forget it.
     */
    public function cacheKey(): string
    {
        return self::CACHE_KEY;
    }

    /**
     * @return list<array{loc: string, lastmod: string|null}>
     */
    private function collect(): array
    {
        /** @var array<string, array{loc: string, lastmod: string|null}> $rows */
        $rows = [];

        foreach ($this->subjectClasses() as $class) {
            $this->collectFrom($class, $rows);
        }

        return array_values($rows);
    }

    /**
     * @param  class-string<Model>  $class
     * @param  array<string, array{loc: string, lastmod: string|null}>  $rows
     */
    private function collectFrom(string $class, array &$rows): void
    {
        $subject = new $class;

        // A subject that cannot say which rows are reachable is read whole;
        // its facts still decide what is published here.
        $query = $subject instanceof ProvidesSitemapQuery
            ? $subject->sitemapQuery()
            : $subject->newQuery();

        $query->chunkById(self::CHUNK, function (Collection $records) use (&$rows): void {
            foreach ($records as $record) {
                if (! $record instanceof ProvidesSeoFacts) {
                    continue;
                }

                $facts = $record->seoFacts();

                // The head decides, not the facts alone: an editor may pin
                // `noindex` on a record whose facts would invite a crawler in,
                // and this file must not then name that page.
                if ($facts === null || ! $this->seo->indexable($record, $facts)) {
                    continue;
                }

                // Two subjects may answer for the same page; the first answer
                // wins rather than handing a crawler the same URL twice.
                $loc = $record->seoUrl();
                $rows[$loc] ??= ['loc' => $loc, 'lastmod' => $facts->dateModified];
            }
        });
    }

    /**
     * The declared subjects, read once and kept in config order.
     *
     * @return list<class-string<Model>>
     */
    private function subjectClasses(): array
    {
        /** @var list<class-string<Model>> $classes */
        $classes = [];

        foreach ((array) config('seo.sitemap.subjects', []) as $class) {
            if (! is_string($class) || ! is_subclass_of($class, Model::class)) {
                continue;
            }

            /** @var class-string<Model> $class */
            $classes[] = $class;
        }

        return array_values(array_unique($classes));
    }

    private function ttl(): \DateTimeInterface
    {
        $hours = (int) config('seo.sitemap.ttl_hours', 12);

        return now()->addHours(max(1, $hours));
    }
}
