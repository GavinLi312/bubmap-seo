<?php

namespace Bubmap\Seo\Tests\Fixtures;

use Bubmap\Seo\Contracts\ProvidesSeoFacts;
use Bubmap\Seo\Data\SeoFactsData;
use Illuminate\Database\Eloquent\Model;

/**
 * A record that answers the facts contract and nothing else.
 *
 * It carries no `HasSeo` trait and no sitemap query, so the package has to
 * fall back to the table read whole and to facts-only decisions.
 */
class ArchivePost extends Model implements ProvidesSeoFacts
{
    protected $table = 'posts';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'is_listed' => 'boolean',
        ];
    }

    public function seoUrl(): string
    {
        return url('/archive/'.$this->slug);
    }

    public function seoFacts(): ?SeoFactsData
    {
        if (! $this->is_listed) {
            return null;
        }

        return new SeoFactsData(
            title: $this->title,
            description: $this->excerpt,
            dateModified: $this->updated_at?->toAtomString(),
            indexable: $this->is_published,
        );
    }
}
