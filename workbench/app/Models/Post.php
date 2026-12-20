<?php

namespace Workbench\App\Models;

use Bubmap\Seo\Concerns\HasSeo;
use Bubmap\Seo\Contracts\ProvidesSeoFacts;
use Bubmap\Seo\Contracts\ProvidesSitemapQuery;
use Bubmap\Seo\Data\BreadcrumbItemData;
use Bubmap\Seo\Data\SeoFactsData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Workbench\Database\Factories\PostFactory;

/**
 * The curated record the workbench plays with.
 *
 * It answers both contracts a host model may answer: facts for the page head
 * and a sitemap query so unpublished drafts are never read into the list.
 */
class Post extends Model implements ProvidesSeoFacts, ProvidesSitemapQuery
{
    use HasFactory;
    use HasSeo;

    protected $fillable = [
        'title',
        'slug',
        'excerpt',
        'cover_url',
        'is_published',
        'is_listed',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'is_listed' => 'boolean',
        ];
    }

    protected static function newFactory(): PostFactory
    {
        return PostFactory::new();
    }

    public function seoUrl(): string
    {
        return url('/posts/'.$this->slug);
    }

    public function seoFacts(): ?SeoFactsData
    {
        // A record that is not listed has no page a head could describe.
        if (! $this->is_listed) {
            return null;
        }

        return new SeoFactsData(
            title: $this->title,
            description: $this->excerpt,
            image: $this->cover_url,
            type: 'article',
            breadcrumbs: [
                new BreadcrumbItemData('Home', url('/')),
                new BreadcrumbItemData('Posts', url('/posts')),
                new BreadcrumbItemData($this->title),
            ],
            facts: ['post' => $this->slug],
            dateModified: $this->updated_at?->toAtomString(),
            indexable: $this->is_published,
        );
    }

    public function sitemapQuery(): Builder
    {
        return $this->newQuery()->where('is_published', true);
    }
}
