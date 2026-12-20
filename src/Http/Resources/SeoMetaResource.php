<?php

namespace Bubmap\Seo\Http\Resources;

use Bubmap\Seo\Data\SeoMetaStateData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One subject's override state.
 *
 * `override` feeds the form (null is "derive this one"), `derived` feeds the
 * "from data" button, `effective` feeds the preview, and `sources` lets the
 * panel label a generated value as such. `draft` tells the panel that the
 * values in `override` are a suggestion no page is reading yet.
 */
class SeoMetaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SeoMetaStateData $state */
        $state = $this->resource;

        return [
            'subject' => $state->subject,
            'id' => $state->id,
            'override' => $state->override,
            'derived' => $state->derived,
            'effective' => $state->effective,
            'sources' => $state->sources,
            'draft' => $state->isDraft,
            'image' => $state->image,
            'og_image' => $state->ogImage,
        ];
    }
}
