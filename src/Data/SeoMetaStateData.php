<?php

namespace Bubmap\Seo\Data;

use Spatie\LaravelData\Data;

/**
 * One subject's metadata as the override panel reads it.
 *
 * `override` is what an editor pinned (null means "derive it"), `derived` is
 * what the subject says about itself, `effective` is what the chain currently
 * resolves to, and `sources` names the layer each effective value came from,
 * so the panel can say "generated" instead of showing a value as if a person
 * had written it.
 *
 * A draft row fills `override` so the form has somewhere to start, but the
 * effective values keep naming the derived layer: nothing a machine wrote is
 * published until a person saves it.
 */
class SeoMetaStateData extends Data
{
    /**
     * @param  array<string, string|null>  $override
     * @param  array<string, string|null>  $derived
     * @param  array<string, string|null>  $effective
     * @param  array<string, string>  $sources
     */
    public function __construct(
        public string $subject,
        public int $id,
        public array $override,
        public array $derived,
        public array $effective,
        public array $sources,
        public bool $isDraft = false,
        /** The picture the social card shows once every fallback is applied. */
        public ?string $image = null,
        /** The upload pinned on the row itself, if the editor added one. */
        public ?string $ogImage = null,
    ) {}
}
