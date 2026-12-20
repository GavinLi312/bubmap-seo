<?php

use Bubmap\Seo\Data\BreadcrumbItemData;
use Bubmap\Seo\Data\SeoFactsData;
use Bubmap\Seo\Schema\JsonLdGraph;
use Bubmap\Seo\Tests\Fixtures\OrganizationNode;

/**
 * @return array<string, mixed>
 */
function decodeGraph(string $json): array
{
    return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
}

function pageFacts(array $overrides = []): SeoFactsData
{
    return new SeoFactsData(...[
        'title' => 'Central Library Baby Room',
        'description' => 'A quiet room on the ground floor.',
        'type' => 'article',
        'breadcrumbs' => [
            new BreadcrumbItemData('Home', 'http://localhost'),
            new BreadcrumbItemData('Central Library Baby Room'),
        ],
        'dateModified' => '2026-12-01T10:00:00+00:00',
        ...$overrides,
    ]);
}

it('declares the site, the page and the trail of an indexable page', function () {
    $graph = decodeGraph((string) JsonLdGraph::for(pageFacts([
        'facts' => ['page' => 'room'],
    ]), 'http://localhost/rooms/central'));

    expect($graph['@context'])->toBe('https://schema.org')
        ->and(array_column($graph['@graph'], '@type'))
        ->toBe(['WebSite', 'WebPage', 'BreadcrumbList']);

    expect($graph['@graph'][0])->toBe([
        '@type' => 'WebSite',
        '@id' => 'http://localhost#website',
        'name' => 'Bubmap',
    ]);

    expect($graph['@graph'][1])->toBe([
        '@type' => 'WebPage',
        '@id' => 'http://localhost/rooms/central#webpage',
        'name' => 'Central Library Baby Room',
        'description' => 'A quiet room on the ground floor.',
        'url' => 'http://localhost/rooms/central',
        'isPartOf' => ['@id' => 'http://localhost#website'],
        'dateModified' => '2026-12-01T10:00:00+00:00',
    ]);
});

it('states the locale of a site that publishes one', function () {
    config()->set('seo.defaults.locale', 'en-AU');

    $graph = decodeGraph((string) JsonLdGraph::for(pageFacts(), 'http://localhost/rooms/central'));

    expect($graph['@graph'][0]['inLanguage'])->toBe('en-AU');
});

it('leaves the final breadcrumb without a link', function () {
    $graph = decodeGraph((string) JsonLdGraph::for(pageFacts([
        'facts' => ['page' => 'room'],
    ]), 'http://localhost/rooms/central'));

    $crumbs = $graph['@graph'][2];

    expect($crumbs)->toBe([
        '@type' => 'BreadcrumbList',
        '@id' => 'http://localhost/rooms/central#breadcrumb',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => 'http://localhost'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Central Library Baby Room'],
        ],
    ]);
});

it('names no site for a page that declines indexing', function () {
    $graph = decodeGraph((string) JsonLdGraph::for(pageFacts(['indexable' => false]), 'http://localhost/rooms/central'));

    expect(array_column($graph['@graph'], '@type'))->toBe(['BreadcrumbList']);
});

it('composes no graph for a page with nothing to declare', function () {
    $facts = new SeoFactsData(title: 'Filtered list', indexable: false);

    expect(JsonLdGraph::for($facts, 'http://localhost/list'))->toBeNull();
});

it('adds the host nodes that apply to the facts', function () {
    config()->set('seo.schema.nodes', [
        OrganizationNode::class,
        stdClass::class,
    ]);

    $applying = decodeGraph((string) JsonLdGraph::for(pageFacts([
        'facts' => ['organization' => 'Bubmap'],
    ]), 'http://localhost/rooms/central'));

    $declining = decodeGraph((string) JsonLdGraph::for(pageFacts(), 'http://localhost/rooms/central'));

    expect(array_column($applying['@graph'], '@type'))
        ->toBe(['WebSite', 'Organization', 'BreadcrumbList']);

    expect($applying['@graph'][1])->toBe([
        '@type' => 'Organization',
        '@id' => 'http://localhost/rooms/central#organization',
        'name' => 'Bubmap',
    ]);

    expect(array_column($declining['@graph'], '@type'))
        ->toBe(['WebSite', 'BreadcrumbList']);
});

it('encodes record text so it cannot close the script element', function () {
    $json = (string) JsonLdGraph::for(pageFacts([
        'title' => 'Room </script><script>alert(1)</script>',
        'facts' => ['page' => 'room'],
    ]), 'http://localhost/rooms/central');

    expect($json)->not->toContain('</script>')
        ->not->toContain('<script>');

    $graph = decodeGraph($json);

    expect($graph['@graph'][1]['name'])->toBe('Room </script><script>alert(1)</script>');
});

it('substitutes invalid UTF-8 instead of failing the whole graph', function () {
    $json = (string) JsonLdGraph::for(pageFacts([
        'title' => "Broken \xB1\x31 bytes",
        'facts' => ['page' => 'room'],
    ]), 'http://localhost/rooms/central');

    expect($json)->toBeString()
        ->and(decodeGraph($json)['@graph'][1]['name'])->toContain('Broken');
});
