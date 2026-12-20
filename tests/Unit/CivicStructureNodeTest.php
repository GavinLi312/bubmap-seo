<?php

use Bubmap\Seo\Data\SeoFactsData;
use Bubmap\Seo\Schema\CivicStructureNode;

function civicFacts(array $overrides = [], array $facts = []): SeoFactsData
{
    return new SeoFactsData(
        title: 'Baby change room',
        dateModified: $overrides['dateModified'] ?? null,
        indexable: $overrides['indexable'] ?? true,
        facts: [
            'name' => 'Central Library Baby Room',
            'category' => 'baby_change',
            'line1' => '100 Hay St',
            'city' => 'Perth',
            'state' => 'WA',
            'postcode' => '6000',
            ...$facts,
        ],
    );
}

it('only describes a place that names itself, its category and a location', function () {
    $url = 'http://localhost/rooms/central';

    expect(CivicStructureNode::supports(civicFacts()))->toBeTrue()
        ->and(CivicStructureNode::supports(new SeoFactsData(title: 'x')))->toBeFalse()
        ->and(CivicStructureNode::supports(civicFacts([], ['category' => null])))->toBeFalse()
        ->and(CivicStructureNode::supports(civicFacts([], ['name' => null])))->toBeFalse()
        ->and(CivicStructureNode::supports(civicFacts([], ['line1' => null, 'city' => null])))->toBeFalse();

    expect((new CivicStructureNode(civicFacts(), $url))->toArray())->not->toBeEmpty();
});

it('builds the place node from the facts the record carries', function () {
    $node = (new CivicStructureNode(civicFacts([
        'dateModified' => '2026-12-01T10:00:00+00:00',
    ], [
        'coordinates' => ['latitude' => '-31.9505', 'longitude' => '115.8605'],
        'source_url' => 'https://example.com/source',
        'images' => ['https://cdn.example.com/room.jpg'],
    ]), 'http://localhost/rooms/central'))->toArray();

    expect($node)->toMatchArray([
        '@type' => 'CivicStructure',
        '@id' => 'http://localhost/rooms/central#place',
        'name' => 'Central Library Baby Room',
        'additionalType' => 'https://schema.org/PublicToilet',
        'publicAccess' => true,
        'isAccessibleForFree' => true,
        'sameAs' => 'https://example.com/source',
        'image' => ['https://cdn.example.com/room.jpg'],
        'dateModified' => '2026-12-01T10:00:00+00:00',
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => '100 Hay St',
            'addressLocality' => 'Perth',
            'addressRegion' => 'WA',
            'postalCode' => '6000',
            'addressCountry' => 'AU',
        ],
        'geo' => [
            '@type' => 'GeoCoordinates',
            'latitude' => -31.9505,
            'longitude' => 115.8605,
        ],
    ]);
});

it('leaves out the keys a record has no facts for', function () {
    $node = (new CivicStructureNode(civicFacts([], [
        'coordinates' => ['latitude' => 'not a number', 'longitude' => '115.86'],
    ]), 'http://localhost/rooms/central'))->toArray();

    expect($node)->not->toHaveKeys(['geo', 'sameAs', 'image', 'dateModified', 'aggregateRating', 'review']);
});

it('keeps a postal address that names only the city', function () {
    $node = (new CivicStructureNode(civicFacts([], [
        'line1' => null,
        'state' => null,
        'postcode' => null,
    ]), 'http://localhost/rooms/central'))->toArray();

    expect($node['address'])->toBe([
        '@type' => 'PostalAddress',
        'addressLocality' => 'Perth',
        'addressCountry' => 'AU',
    ]);
});

it('groups days that share an opening window into one specification', function () {
    $node = (new CivicStructureNode(civicFacts([], [
        'hours' => [
            ['day_of_week' => 1, 'start_at' => '09:00:00', 'end_at' => '17:00:00', 'type' => 'regular'],
            ['day_of_week' => 2, 'start_at' => '09:00:00', 'end_at' => '17:00:00', 'type' => 'regular'],
            ['day_of_week' => 3, 'is_closed' => true],
            ['day_of_week' => 4, 'start_at' => '10:00:00', 'end_at' => '14:00:00', 'type' => 'regular'],
        ],
    ]), 'http://localhost/rooms/central'))->toArray();

    expect($node['openingHoursSpecification'])->toBe([
        [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Monday', 'Tuesday'],
            'opens' => '09:00',
            'closes' => '17:00',
        ],
        [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Thursday'],
            'opens' => '10:00',
            'closes' => '14:00',
        ],
    ]);
});

it('reads a rule with no weekday as every day and a 24 hour rule as the whole day', function () {
    $node = (new CivicStructureNode(civicFacts([], [
        'hours' => [
            ['day_of_week' => null, 'start_at' => null, 'end_at' => null, 'type' => '24_hours'],
        ],
    ]), 'http://localhost/rooms/central'))->toArray();

    expect($node['openingHoursSpecification'])->toBe([
        [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
            'opens' => '00:00',
            'closes' => '23:59',
        ],
    ]);
});

it('skips an opening rule it cannot read', function () {
    $node = (new CivicStructureNode(civicFacts([], [
        'hours' => [
            ['day_of_week' => 9, 'start_at' => '09:00:00', 'end_at' => '17:00:00'],
            ['day_of_week' => 1, 'start_at' => 'sometime', 'end_at' => '17:00:00'],
            'not an array',
        ],
    ]), 'http://localhost/rooms/central'))->toArray();

    expect($node)->not->toHaveKey('openingHoursSpecification');
});

it('publishes a rating only once enough people have left one', function () {
    $two = (new CivicStructureNode(civicFacts([], [
        'ratings_count' => 2,
        'rating' => 4.5,
    ]), 'http://localhost/rooms/central'))->toArray();

    $three = (new CivicStructureNode(civicFacts([], [
        'reviews_count' => 3,
        'rating' => '4.5',
    ]), 'http://localhost/rooms/central'))->toArray();

    expect($two)->not->toHaveKey('aggregateRating')
        ->and($three['aggregateRating'])->toBe([
            '@type' => 'AggregateRating',
            'ratingValue' => 4.5,
            'reviewCount' => 3,
            'bestRating' => 5,
        ]);
});

it('publishes a review only when it names its author', function () {
    $anonymous = (new CivicStructureNode(civicFacts([], [
        'review' => ['rating' => 5, 'body' => 'Clean and quiet'],
    ]), 'http://localhost/rooms/central'))->toArray();

    $named = (new CivicStructureNode(civicFacts([], [
        'review' => [
            'author' => 'Jane',
            'rating' => 4,
            'body' => 'Clean and quiet',
            'date' => '2026-11-20',
        ],
    ]), 'http://localhost/rooms/central'))->toArray();

    expect($anonymous)->not->toHaveKey('review')
        ->and($named['review'])->toBe([
            '@type' => 'Review',
            'author' => ['@type' => 'Person', 'name' => 'Jane'],
            'reviewRating' => ['@type' => 'Rating', 'ratingValue' => 4, 'bestRating' => 5],
            'reviewBody' => 'Clean and quiet',
            'datePublished' => '2026-11-20',
        ]);
});
