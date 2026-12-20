<?php

namespace Bubmap\Seo\Schema;

use Bubmap\Seo\Data\BreadcrumbItemData;

/**
 * The trail above a page, as a crawler reads it.
 *
 * The page itself is the last step and carries no link, so its item is a name
 * without a URL: pointing at the page the visitor is already on tells a search
 * result nothing the page has not already said.
 */
final class BreadcrumbListNode
{
    /**
     * @param  array<int, BreadcrumbItemData>  $items
     */
    public function __construct(
        private readonly array $items,
        private readonly string $url,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $elements = [];

        foreach (array_values($this->items) as $position => $item) {
            $elements[] = array_filter([
                '@type' => 'ListItem',
                'position' => $position + 1,
                'name' => $item->label,
                'item' => $item->url,
            ], static fn (mixed $value): bool => $value !== null && $value !== '');
        }

        return [
            '@type' => 'BreadcrumbList',
            '@id' => $this->url.'#breadcrumb',
            'itemListElement' => $elements,
        ];
    }
}
