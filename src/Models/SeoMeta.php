<?php

namespace Bubmap\Seo\Models;

use Bubmap\Seo\Factories\SeoMetaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * The human override for one page's metadata.
 *
 * A row is an exception, not a copy: every field is optional and a null means
 * "derive it from the record's facts". The table is expected to stay small.
 *
 * A row can also be a draft: the batch that prepares the highest-value pages
 * fills one in so a person has somewhere to start. A draft answers the panel
 * but never the head, because nobody has read it yet.
 *
 * @property int $id
 * @property bool $is_draft
 * @property string|null $title
 * @property string|null $description
 * @property string|null $canonical_url
 * @property string|null $og_title
 * @property string|null $og_description
 * @property string|null $robots
 */
class SeoMeta extends Model implements HasMedia
{
    use HasFactory;
    use InteractsWithMedia;

    /**
     * Every column an editor may pin, in the order the panel shows them.
     *
     * The builder, the controller's delete-when-empty rule and the panel all
     * read this one list, so adding a pinnable column cannot leave one of them
     * behind.
     */
    public const OVERRIDE_FIELDS = [
        'title',
        'description',
        'og_title',
        'og_description',
        'canonical_url',
        'robots',
    ];

    /**
     * `is_draft` is written by the batch that prepares drafts, never by the
     * panel: a save through the endpoint is a person confirming the row.
     */
    protected $fillable = [
        ...self::OVERRIDE_FIELDS,
        'is_draft',
    ];

    protected function casts(): array
    {
        return [
            'is_draft' => 'boolean',
        ];
    }

    /**
     * The record this row overrides.
     *
     * @return MorphTo<Model, $this>
     */
    public function seoable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * One social card image per row: an upload replaces the previous one
     * rather than joining a gallery.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('og_image')->singleFile();
    }

    /**
     * The model lives outside the host's own app namespace, so the
     * conventional factory name cannot be guessed from it.
     */
    protected static function newFactory(): SeoMetaFactory
    {
        return SeoMetaFactory::new();
    }
}
