<?php

namespace Bubmap\Seo\Schema;

use Bubmap\Seo\Data\SeoFactsData;

/**
 * The place itself, as a crawler reads it.
 *
 * A node is built only from what the record answers: a fact the host does not
 * carry leaves its key out rather than writing it empty, because an empty
 * `postalCode` claims the address has none and an empty `opens` claims the
 * place opens at no time at all.
 *
 * A key the record does carry is worth one of the fields in `SEO.md` §8.4:
 * `CivicStructure` is the type Google already reads `address`, `geo` and
 * `openingHoursSpecification` from, and `additionalType` says which narrower
 * kind of room this is.
 */
final class CivicStructureNode
{
    /** The shortest run of reviews a rating may be published from. */
    private const MIN_RATINGS = 3;

    /**
     * PHP's `date('w')` order, which `day_of_week` follows.
     *
     * @var list<string>
     */
    private const WEEKDAYS = [
        'Sunday',
        'Monday',
        'Tuesday',
        'Wednesday',
        'Thursday',
        'Friday',
        'Saturday',
    ];

    public function __construct(
        private readonly SeoFactsData $facts,
        private readonly string $url,
    ) {}

    /**
     * Whether the record identifies a place at all.
     *
     * A room with no category or no address is still a page, but calling it a
     * `CivicStructure` would claim an address the record does not have. What
     * such a page keeps is its trail, which `SEO.md` §7 grants it.
     */
    public static function supports(SeoFactsData $facts): bool
    {
        return filled($facts->facts['name'] ?? null)
            && filled($facts->facts['category'] ?? null)
            && (filled($facts->facts['line1'] ?? null) || filled($facts->facts['city'] ?? null));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->withoutEmpties([
            '@type' => 'CivicStructure',
            '@id' => $this->url.'#place',
            'name' => $this->fact('name'),
            // A baby change room is a room a parent walks into, not a public
            // toilet in the street: the narrow type says which one it is
            // without the record having to be a toilet to be described.
            'additionalType' => 'https://schema.org/PublicToilet',
            'address' => $this->address(),
            'geo' => $this->geo(),
            'openingHoursSpecification' => $this->openingHours(),
            'publicAccess' => true,
            'isAccessibleForFree' => true,
            'sameAs' => $this->fact('source_url'),
            'image' => $this->fact('images'),
            'aggregateRating' => $this->aggregateRating(),
            'review' => $this->review(),
            'dateModified' => $this->facts->dateModified,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function address(): ?array
    {
        $address = $this->withoutEmpties([
            '@type' => 'PostalAddress',
            'streetAddress' => $this->fact('line1'),
            'addressLocality' => $this->fact('city'),
            'addressRegion' => $this->fact('state'),
            'postalCode' => $this->fact('postcode'),
            'addressCountry' => 'AU',
        ]);

        // The country alone says nothing a crawler could use; a record that
        // carries no street, suburb or state is one `supports()` already keeps
        // out, so this only guards a node built by hand.
        return count($address) > 2 ? $address : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function geo(): ?array
    {
        $coordinates = $this->fact('coordinates');

        if (! is_array($coordinates)) {
            return null;
        }

        $latitude = $coordinates['latitude'] ?? null;
        $longitude = $coordinates['longitude'] ?? null;

        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            return null;
        }

        return [
            '@type' => 'GeoCoordinates',
            'latitude' => (float) $latitude,
            'longitude' => (float) $longitude,
        ];
    }

    /**
     * The weekly schedule, one specification per distinct window.
     *
     * Days that open and close at the same time share a specification: the
     * vocabulary lets one node name several days, and a crawler reading seven
     * identical nodes learns nothing the single one did not say.
     *
     * @return list<array<string, mixed>>
     */
    private function openingHours(): array
    {
        $hours = $this->fact('hours');

        if (! is_array($hours)) {
            return [];
        }

        /** @var array<string, array{days: list<string>, opens: string, closes: string}> $windows */
        $windows = [];

        foreach ($hours as $hour) {
            if (! is_array($hour) || ($hour['is_closed'] ?? false) === true) {
                continue;
            }

            $opens = $this->clock($hour['start_at'] ?? null, $hour['type'] ?? null, '00:00');
            $closes = $this->clock($hour['end_at'] ?? null, $hour['type'] ?? null, '23:59');
            $days = $this->days($hour['day_of_week'] ?? null);

            if ($opens === null || $closes === null || $days === []) {
                continue;
            }

            $key = $opens.'|'.$closes;
            $windows[$key] ??= ['days' => [], 'opens' => $opens, 'closes' => $closes];
            $windows[$key]['days'] = [...$windows[$key]['days'], ...$days];
        }

        $specifications = [];

        foreach ($windows as $window) {
            $specifications[] = [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => array_values(array_unique($window['days'])),
                'opens' => $window['opens'],
                'closes' => $window['closes'],
            ];
        }

        return $specifications;
    }

    /**
     * A stored `H:i:s` time in the `H:i` the vocabulary reads.
     *
     * A rule that says the place is open around the clock keeps no clock at
     * all, so its window is the whole day rather than a missing key — which is
     * what the `$allDay` value stands in with.
     */
    private function clock(mixed $time, mixed $type, string $allDay): ?string
    {
        if ($type === '24_hours') {
            return $allDay;
        }

        if (! is_string($time) || preg_match('/^\d{2}:\d{2}/', $time) !== 1) {
            return null;
        }

        return substr($time, 0, 5);
    }

    /**
     * @return list<string>
     */
    private function days(mixed $dayOfWeek): array
    {
        // A rule with no weekday runs every day; that is the data's own way of
        // saying so, not a missing value to skip.
        if ($dayOfWeek === null) {
            return self::WEEKDAYS;
        }

        if (! is_numeric($dayOfWeek) || ! isset(self::WEEKDAYS[(int) $dayOfWeek])) {
            return [];
        }

        return [self::WEEKDAYS[(int) $dayOfWeek]];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function aggregateRating(): ?array
    {
        // The average only covers the reviews that left stars, so the count
        // has to be theirs: publishing a larger number next to it would tell a
        // crawler about ratings the page never showed.
        $count = $this->fact('ratings_count') ?? $this->fact('reviews_count');
        $rating = $this->fact('rating');

        // Three ratings are the shortest run worth publishing: fewer than that
        // is a coincidence rather than a rating, and a number Google treats as
        // manipulation.
        if (! is_numeric($count) || (int) $count < self::MIN_RATINGS || ! is_numeric($rating)) {
            return null;
        }

        return [
            '@type' => 'AggregateRating',
            'ratingValue' => (float) $rating,
            'reviewCount' => (int) $count,
            'bestRating' => 5,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function review(): ?array
    {
        $review = $this->fact('review');

        if (! is_array($review)) {
            return null;
        }

        $author = $review['author'] ?? null;
        $rating = $review['rating'] ?? null;

        $node = $this->withoutEmpties([
            '@type' => 'Review',
            // A review is written by a parent, and the name is the one the
            // public page shows: an anonymous author stays anonymous here too.
            'author' => filled($author) ? ['@type' => 'Person', 'name' => $author] : null,
            'reviewRating' => is_numeric($rating) ? ['@type' => 'Rating', 'ratingValue' => (int) $rating, 'bestRating' => 5] : null,
            'reviewBody' => $review['body'] ?? null,
            'datePublished' => $review['date'] ?? null,
        ]);

        // A review that names nobody and rates nothing is not a review a
        // crawler may quote; the tag would be an empty quote.
        return isset($node['author']) ? $node : null;
    }

    private function fact(string $key): mixed
    {
        return $this->facts->facts[$key] ?? null;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function withoutEmpties(array $node): array
    {
        return array_filter(
            $node,
            static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== [],
        );
    }
}
