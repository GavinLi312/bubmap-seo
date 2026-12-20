<?php

namespace Bubmap\Seo\Concerns;

use Bubmap\Seo\Models\SeoMeta;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Gives a curated record the one override row an editor writes for it.
 *
 * The relation name is all the trait needs: `seoable_type` and `seoable_id`
 * derive from `seoMeta`, so no column names are spelled out.
 *
 * A host that prevents lazy loading must eager load the relation wherever a
 * page reads it -- `$record->load(['seoMeta'])` -- or the read throws.
 */
trait HasSeo
{
    /**
     * @return MorphOne<SeoMeta, $this>
     */
    public function seoMeta(): MorphOne
    {
        return $this->morphOne(SeoMeta::class, 'seoable');
    }
}
