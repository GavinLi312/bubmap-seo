<?php

namespace Bubmap\Seo\Tests\Fixtures;

use Bubmap\Seo\Contracts\JsonLdNode;
use Bubmap\Seo\Data\SeoFactsData;

/**
 * A host node that applies when the facts name an organisation.
 */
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

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            '@type' => 'Organization',
            '@id' => $this->url.'#organization',
            'name' => (string) $this->facts->facts['organization'],
        ];
    }
}
