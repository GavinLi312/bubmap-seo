# bubmap/seo

Polymorphic SEO metadata, derived page heads and sitemaps for Inertia applications.

The package resolves every page's head through a three-layer chain:

1. the editor's override row in `seo_metas` (optional, one per model);
2. the facts the model derives from itself (`ProvidesSeoFacts`);
3. the site defaults in `config/seo.php`.

The same chain answers the admin panel, the page head and `sitemap.xml`, so they
never disagree about what a page says.

## Installation

Register the package in the host `composer.json` and install it:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/GavinLi312/bubmap-seo.git" }
    ],
    "require": {
        "bubmap/seo": "^0.2.0"
    }
}
```

```bash
composer update bubmap/seo
php artisan vendor:publish --tag=seo-config
php artisan vendor:publish --tag=seo-migrations
```

The package also requires `spatie/laravel-data` and `spatie/laravel-medialibrary`
in the host application.

## Configuration

`config/seo.php` holds:

| Key | Purpose |
| --- | --- |
| `defaults.title` / `description` / `image` | Site-wide fallbacks. `null` means "derive from the application name" for the title, or draw no tag for the other two. |
| `defaults.locale` | Open Graph locale for the `WebSite` JSON-LD node (for example `en-AU`). `null` omits the key. |
| `defaults.twitter_card` | The `twitter:card` value. |
| `limits.title` / `description` | Character caps applied after the chain resolves. |
| `robots` | The robot instructions an editor may pick from. |
| `subjects` | Curated models keyed by a stable alias. Empty by default. |
| `middleware` / `path` / `name_prefix` | Where the admin endpoints are mounted and who may reach them. |
| `sitemap.subjects` | The model classes that belong in `sitemap.xml`. |
| `sitemap.per_page` / `ttl_hours` | Shard size and cache lifetime of the built list. |
| `schema.nodes` | Host JSON-LD node classes added after the built-in ones. |
| `permissions.manage` | The permission an editor needs to read or write overrides. |

## Registering a subject

```php
// config/seo.php
'subjects' => [
    'post' => App\Models\Post::class,
],
'sitemap' => [
    'subjects' => [App\Models\Post::class],
    // ...
],
'middleware' => ['web', 'auth', 'role:admin'],
```

The model uses the `HasSeo` trait and implements `ProvidesSeoFacts`:

```php
use Bubmap\Seo\Concerns\HasSeo;
use Bubmap\Seo\Contracts\ProvidesSeoFacts;
use Bubmap\Seo\Data\BreadcrumbItemData;
use Bubmap\Seo\Data\SeoFactsData;

class Post extends Model implements ProvidesSeoFacts
{
    use HasSeo;

    public function seoFacts(): ?SeoFactsData
    {
        return new SeoFactsData(
            title: $this->title,
            description: $this->summary,
            image: $this->cover_url,
            breadcrumbs: [new BreadcrumbItemData('Home', url('/'))],
        );
    }

    public function seoUrl(): string
    {
        return route('posts.show', $this);
    }
}
```

Returning `null` from `seoFacts()` means the page should not be indexed. A
subject that owns its own sitemap query can also implement
`ProvidesSitemapQuery`.

## Page head

```php
public function show(Post $post, SeoBuilder $seo)
{
    return inertia('Posts/Show', [
        'seo' => $seo->for($post),
    ]);
}
```

`SeoBuilder::page($key, $facts)` builds the head of a page no model owns, such
as the home page.

## JSON-LD nodes

The graph always evaluates the built-in `WebSite`, `WebPage` and `BreadcrumbList`
nodes. A host adds its own node by implementing `JsonLdNode` and listing the
class under `seo.schema.nodes`:

```php
use Bubmap\Seo\Contracts\JsonLdNode;
use Bubmap\Seo\Data\SeoFactsData;

final class OrganizationNode implements JsonLdNode
{
    public function __construct(
        private readonly SeoFactsData $facts,
        private readonly string $url,
    ) {}

    public static function supports(SeoFactsData $facts): bool
    {
        return filled($facts->facts['organization'] ?? null);
    }

    public function toArray(): array
    {
        // ...
    }
}
```

## Admin overrides

The package registers two endpoints under the configured prefix:
`GET` and `PUT` `admin/api/seo/{subject}/{id}`. They answer the override state
(`override`, `derived`, `effective`, `sources`, `draft`, `image`, `og_image`)
and are gated on the `manage` policy, which reads
`seo.permissions.manage`.

The host ships the panel itself. Build its `config` prop from the subject
alias and the package config:

```php
'seo' => [
    'subject' => app(SeoSubjectRegistry::class)->aliasFor(Post::class),
    'robots' => array_values((array) config('seo.robots')),
    'limits' => [
        'title' => (int) config('seo.limits.title'),
        'description' => (int) config('seo.limits.description'),
    ],
    'canManage' => $request->user()?->can((string) config('seo.permissions.manage')) ?? false,
],
```

A row with `is_draft = true` is a suggestion a command prepared: it fills the
panel but never answers the page, the sitemap or the head until an editor
saves it.

## Sitemap

The package registers `/sitemap.xml` and `/sitemap-{page}.xml`. Only subjects
listed under `seo.sitemap.subjects` are read, and a page whose resolved head
declares `noindex` is left out. The built list is cached under the key returned
by `SitemapBuilder::cacheKey()`.

## Publishing tags

| Tag | Contents |
| --- | --- |
| `seo-config` | `config/seo.php` |
| `seo-migrations` | `seo_metas` table migrations |
