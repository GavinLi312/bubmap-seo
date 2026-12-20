<?php

namespace Bubmap\Seo\Builders;

use Bubmap\Seo\Contracts\ProvidesSeoFacts;
use Bubmap\Seo\Data\SeoData;
use Bubmap\Seo\Data\SeoFactsData;
use Bubmap\Seo\Data\SeoMetaStateData;
use Bubmap\Seo\Models\SeoMeta;
use Bubmap\Seo\Schema\JsonLdGraph;
use Bubmap\Seo\Support\SeoSubjectRegistry;
use Bubmap\Seo\Support\Text;
use Illuminate\Database\Eloquent\Model;

/**
 * Resolves one subject's metadata through the fallback chain.
 *
 * Three layers answer each field, in order: the editor's override row, the
 * facts the model derives from itself, then the site defaults in config. The
 * chain lives in one place so the panel, the page head and the sitemap can
 * never disagree about what a page says.
 */
class SeoBuilder
{
    /**
     * The caps a host gets when its own `limits` block does not name one.
     *
     * Publishing a config replaces the whole block, so a host that names only
     * the title cap must not silently lose the description cap with it.
     *
     * The title cap leaves room for the site suffix a layout appends after the
     * builder is done, so a whole document title stays inside the sixty
     * characters a search result shows. A host whose suffix runs longer
     * publishes its own cap.
     */
    private const DEFAULT_LIMITS = [
        'title' => 51,
        'description' => 158,
    ];

    /**
     * The fields a suggested row starts from.
     *
     * These are the ones a person has to write; the social card copies the
     * pair unless it is given its own, and a canonical is the page's own
     * address rather than a decision.
     */
    private const DRAFT_FIELDS = ['title', 'description'];

    public function __construct(private readonly SeoSubjectRegistry $subjects) {}

    /**
     * What the panel reads: the pinned values, the resolved values, and the
     * layer each resolved value came from.
     */
    public function state(Model $subject): SeoMetaStateData
    {
        $meta = $this->metaFor($subject);

        // A draft row is a suggestion for the form, not a decision: the head
        // keeps answering from the facts until a person saves the row.
        $override = $meta !== null && ! $meta->is_draft ? $meta : null;

        $facts = $subject instanceof ProvidesSeoFacts ? $subject->seoFacts() : null;

        $url = $this->derivedUrl($subject);

        $derived = $this->derivedValues($subject, $facts, $url);

        [$effective, $sources] = $this->chain($override, $facts, $url);

        // The panel previews the production chain; the non-production rule that
        // forces `noindex` regardless of editor input belongs to the page head
        // (SEO-04) rather than here.
        [$effective['robots'], $sources['robots']] = $this->resolveField(
            $this->pinned($override, 'robots'),
            $this->derivedRobots($subject, $facts),
            'index,follow',
        );

        // A social card copies the page's own pair unless an editor wrote a
        // separate one, so an inherited value keeps the source it inherits.
        foreach (['og_title' => 'title', 'og_description' => 'description'] as $field => $copied) {
            $pinned = $this->pinned($override, $field);

            $effective[$field] = $pinned ?? $effective[$copied];
            $sources[$field] = $pinned === null ? $sources[$copied] : 'override';
        }

        return new SeoMetaStateData(
            subject: $this->subjects->aliasFor($subject) ?? $subject::class,
            id: (int) $subject->getKey(),
            // The row itself, draft or not: this is the form's starting point.
            override: $this->pinnedFields($meta),
            derived: $this->inPanelOrder($derived),
            effective: $this->inPanelOrder($effective),
            sources: $this->inPanelOrder($sources),
            isDraft: (bool) $meta?->is_draft,
            image: $this->image($override, $facts),
            ogImage: $this->overrideImage($meta),
        );
    }

    /**
     * The starting point for a row nobody has confirmed yet.
     *
     * Only the fields the record itself answers are copied: a site default is
     * the site speaking for every page, so pinning it would turn the site's own
     * tagline into a decision about this page and make the row look finished
     * before anyone has read it. The fields are the two a person writes,
     * because a social card inherits them and a canonical derives from the
     * URL.
     *
     * @return array<string, string|null>
     */
    public function draft(Model $subject): array
    {
        $facts = $subject instanceof ProvidesSeoFacts ? $subject->seoFacts() : null;
        $url = $this->derivedUrl($subject);

        [$values, $sources] = $this->chain(null, $facts, $url);

        $draft = [];

        foreach (self::DRAFT_FIELDS as $field) {
            if (($sources[$field] ?? null) === 'derived') {
                $draft[$field] = $values[$field];
            }
        }

        return $draft;
    }

    /**
     * What the subject says about itself, for the panel's "from data" button.
     *
     * These are the values the head would publish with no row at all, read
     * through the same chain the page uses so the button cannot offer a draft
     * the page could never render. A field the site default answered is left
     * empty: the button pins what it receives, and the site speaking for every
     * page is not this page's own data.
     *
     * @return array<string, string|null>
     */
    private function derivedValues(Model $subject, ?SeoFactsData $facts, ?string $url): array
    {
        [$values, $sources] = $this->chain(null, $facts, $url);

        foreach (array_keys($values) as $field) {
            if (($sources[$field] ?? null) !== 'derived') {
                $values[$field] = null;
            }
        }

        [$values['robots']] = $this->resolveField(
            null,
            $this->derivedRobots($subject, $facts),
            'index,follow',
        );

        // The social card inherits the page's pair until someone writes a
        // separate one, so the draft starts as the same copy.
        $values['og_title'] = $values['title'];
        $values['og_description'] = $values['description'];

        return $values;
    }

    /**
     * The head of the page a model is published on.
     *
     * Every field is answered once here -- pinned row, then the model's own
     * facts, then the site default -- so the page, the sitemap and the panel
     * can never disagree about what this record says.
     */
    public function for(ProvidesSeoFacts $subject): SeoData
    {
        return $this->build(
            facts: $subject->seoFacts(),
            override: $subject instanceof Model ? $this->overrideFor($subject) : null,
            url: $subject->seoUrl(),
        );
    }

    /**
     * Whether the head of this subject's page invites a crawler in.
     *
     * The sitemap asks this rather than reading the facts itself: a pinned
     * `robots` value outranks the facts in the head, so a list built from the
     * facts alone can name a URL that answers `noindex`. Facts already read
     * for another purpose are passed in rather than asked for twice.
     */
    public function indexable(ProvidesSeoFacts $subject, ?SeoFactsData $facts = null): bool
    {
        $facts ??= $subject->seoFacts();

        $override = $subject instanceof Model ? $this->overrideFor($subject) : null;

        return str_starts_with($this->robots($override, $facts), 'index');
    }

    /**
     * The head of a page no model owns, such as the homepage.
     *
     * Nothing can be pinned for such a page, so the chain starts at its facts.
     * Its canonical is the address it is being served on, which is what the
     * page would name about itself if nothing else did.
     */
    public function page(string $key, SeoFactsData $facts): SeoData
    {
        return $this->build(
            facts: $facts,
            override: null,
            url: url()->current(),
            page: $key,
        );
    }

    private function build(?SeoFactsData $facts, ?SeoMeta $override, string $url, ?string $page = null): SeoData
    {
        [$values] = $this->chain($override, $facts, $url);

        $title = Text::truncate((string) $values['title'], $this->limit('title'));

        $description = $values['description'];
        $description = $description === null ? null : Text::truncate($description, $this->limit('description'));

        return new SeoData(
            title: $title,
            description: $description,
            canonical: $values['canonical_url'],
            robots: $this->robots($override, $facts),
            image: $this->image($override, $facts),
            type: $facts === null ? 'website' : $facts->type,
            // A social card shows the page's own pair unless an editor wrote
            // a separate one, so the copy happens after the limits are applied.
            ogTitle: $this->pinned($override, 'og_title') ?? $title,
            ogDescription: $this->pinned($override, 'og_description') ?? $description,
            twitterCard: $this->nonBlank(config('seo.defaults.twitter_card')) ?? 'summary_large_image',
            breadcrumbs: $facts === null ? [] : $facts->breadcrumbs,
            // The graph is assembled from the same facts the rest of the head
            // reads, so a page cannot claim a record the head does not name.
            jsonLd: $facts === null ? null : JsonLdGraph::for($facts, $url),
            page: $page,
        );
    }

    /**
     * The chain, once: what each field resolves to, and the layer that said so.
     *
     * The panel and the page head both read this, so a rule added for one of
     * them cannot leave the other one behind.
     *
     * @return array{0: array<string, string|null>, 1: array<string, string>}
     */
    private function chain(?SeoMeta $override, ?SeoFactsData $facts, ?string $url): array
    {
        $layers = [
            'title' => [$facts?->title, $this->defaultTitle()],
            'description' => [$facts?->description, config('seo.defaults.description')],
            // A page that asks not to be indexed has no canonical to point at:
            // telling a search result which URL a filtered or half-filled page
            // belongs to is the opposite of what the omission is for.
            'canonical_url' => [$facts !== null && $facts->indexable ? $url : null, null],
        ];

        /** @var array<string, string|null> $effective */
        $effective = [];

        /** @var array<string, string> $sources */
        $sources = [];

        foreach ($layers as $field => [$derived, $default]) {
            [$effective[$field], $sources[$field]] = $this->resolveField(
                $this->pinned($override, $field),
                $this->nonBlank($derived),
                $this->nonBlank($default),
            );
        }

        return [$effective, $sources];
    }

    /**
     * Which instruction the page carries.
     *
     * Outside production nothing may be indexed, whatever an editor pinned:
     * a beta site surfacing in a search result is the accident this rule
     * exists to prevent, and robots.txt does not stop a URL that is already
     * linked. Inside production the pinned value wins, then the model's own
     * answer about whether the page deserves an entry.
     */
    private function robots(?SeoMeta $override, ?SeoFactsData $facts): string
    {
        if (! app()->isProduction()) {
            return 'noindex,follow';
        }

        return $this->pinned($override, 'robots') ?? $this->robotsForFacts($facts);
    }

    private function robotsForFacts(?SeoFactsData $facts): string
    {
        return $facts?->indexable ? 'index,follow' : 'noindex,follow';
    }

    private function image(?SeoMeta $override, ?SeoFactsData $facts): ?string
    {
        $image = $this->overrideImage($override)
            ?? $this->nonBlank($facts?->image)
            ?? $this->nonBlank(config('seo.defaults.image'));

        // A host names artwork it ships as a path under its own domain, while
        // a photo arrives with its whole address already. A social card is
        // read away from the page, so it has nothing to resolve a path
        // against and every image has to leave here absolute.
        return $image !== null && str_starts_with($image, '/')
            ? url($image)
            : $image;
    }

    private function overrideImage(?SeoMeta $override): ?string
    {
        if ($override === null) {
            return null;
        }

        // The media relation is read through a load rather than a lazy access:
        // the host guards against N+1 queries, and that guard turns the lazy
        // form into an exception on every non-production run.
        $override->loadMissing('media');

        return $this->nonBlank($override->getFirstMediaUrl('og_image'));
    }

    private function defaultTitle(): ?string
    {
        $title = $this->nonBlank(config('seo.defaults.title'));

        if ($title !== null) {
            return $title;
        }

        // A package cannot know a site's tagline; when the host leaves the
        // default null, the application name is the most honest fallback.
        return $this->nonBlank(config('app.name'));
    }

    private function limit(string $field): int
    {
        $limit = config('seo.limits.'.$field);

        return is_numeric($limit) ? (int) $limit : (self::DEFAULT_LIMITS[$field] ?? 0);
    }

    private function nonBlank(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * The pinned row, read through the relation.
     *
     * A subject that answers the facts contract is not obliged to carry meta,
     * so a record without the trait simply has no override layer.
     */
    private function overrideFor(Model $subject): ?SeoMeta
    {
        $meta = $this->metaFor($subject);

        // A draft has not been confirmed by a person, so it never answers the
        // page, the sitemap or the public head.
        return $meta !== null && ! $meta->is_draft ? $meta : null;
    }

    /**
     * The row the relation holds, whichever state it is in.
     *
     * The panel needs a draft as much as a pinned row -- it is the form's
     * starting point -- while every public reader goes through
     * `overrideFor()`, which drops it.
     */
    private function metaFor(Model $subject): ?SeoMeta
    {
        if (! method_exists($subject, 'seoMeta')) {
            return null;
        }

        $subject->loadMissing('seoMeta');

        $meta = $subject->getRelation('seoMeta');

        return $meta instanceof SeoMeta ? $meta : null;
    }

    /**
     * @param  array<string, string|null>  $values
     * @return array<string, string|null>
     */
    private function inPanelOrder(array $values): array
    {
        $ordered = [];

        foreach (SeoMeta::OVERRIDE_FIELDS as $field) {
            $ordered[$field] = $values[$field] ?? null;
        }

        return $ordered;
    }

    /**
     * @return array<string, string|null>
     */
    private function pinnedFields(?SeoMeta $override): array
    {
        $values = [];

        foreach (SeoMeta::OVERRIDE_FIELDS as $field) {
            $values[$field] = $this->pinned($override, $field);
        }

        return $values;
    }

    private function pinned(?SeoMeta $override, string $field): ?string
    {
        return $this->nonBlank($override?->getAttribute($field));
    }

    private function derivedUrl(Model $subject): ?string
    {
        return $subject instanceof ProvidesSeoFacts ? $subject->seoUrl() : null;
    }

    /**
     * Whether the page may be indexed is the model's answer, so the builder
     * only turns it into the stored instruction.
     *
     * A subject that answers the facts contract with null is saying "do not
     * index this page"; one that does not answer the contract at all has no
     * opinion, and the chain falls through to the default.
     */
    private function derivedRobots(Model $subject, ?SeoFactsData $facts): ?string
    {
        if ($facts !== null) {
            return $this->robotsForFacts($facts);
        }

        return $subject instanceof ProvidesSeoFacts ? 'noindex,follow' : null;
    }

    /**
     * @return array{0: string|null, 1: string}
     */
    private function resolveField(?string $pinned, ?string $derived, ?string $default): array
    {
        if ($pinned !== null) {
            return [$pinned, 'override'];
        }

        if ($derived !== null && $derived !== '') {
            return [$derived, 'derived'];
        }

        return [$default, 'default'];
    }
}
