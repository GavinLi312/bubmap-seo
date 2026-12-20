<?php

namespace Bubmap\Seo\Factories;

use Bubmap\Seo\Models\SeoMeta;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeoMeta>
 */
class SeoMetaFactory extends Factory
{
    protected $model = SeoMeta::class;

    /**
     * The subject is left out on purpose: the package cannot know which models
     * a host curates, so every caller names its own with
     * `->for($record, 'seoable')`.
     *
     * Only the copy an editor typically writes is filled; the canonical URL
     * and robots stay empty, which is how a row says "derive these".
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'description' => fake()->sentence(12),
            'canonical_url' => null,
            'og_title' => null,
            'og_description' => null,
            'robots' => null,
        ];
    }
}
