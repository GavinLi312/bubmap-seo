<?php

use Bubmap\Seo\Support\Text;

it('leaves text that already fits untouched', function () {
    expect(Text::truncate('  Short text  ', 20))->toBe('Short text');
});

it('cuts on a word boundary and marks the cut', function () {
    expect(Text::truncate('The quick brown fox jumps over the lazy dog', 20))
        ->toBe('The quick brown…');
});

it('drops trailing punctuation before adding the ellipsis', function () {
    expect(Text::truncate('Hello world, again', 14))->toBe('Hello world…');
});

it('cuts a word longer than the limit at the limit', function () {
    expect(Text::truncate('Supercalifragilistic', 10))->toBe('Supercali…');
});

it('treats a limit of zero or less as no limit at all', function () {
    expect(Text::truncate('No limit here', 0))->toBe('No limit here')
        ->and(Text::truncate('No limit here', -5))->toBe('No limit here');
});

it('joins the fragments that survived, once each', function () {
    expect(Text::sentence(['Room', null, '   ', 'Room', 'Perth']))
        ->toBe('Room Perth');

    expect(Text::sentence(['Room', null, 'Perth'], ' · '))
        ->toBe('Room · Perth');
});

it('keeps a title distinct with the street and the city it knows', function () {
    expect(Text::uniqueTitle('Baby change', 'Perth', 'Hay St'))
        ->toBe('Baby change · Hay St · Perth');

    expect(Text::uniqueTitle('Baby change', 'Perth', null))
        ->toBe('Baby change · Perth');
});

it('reads only the opening paragraph of a body as its description', function () {
    $body = "First line\nwrapped.\n\nSecond paragraph that is ignored.";

    expect(Text::plain($body, 158))->toBe('First line wrapped.');
});

it('answers null for a body with no words in it', function () {
    expect(Text::plain(null, 158))->toBeNull()
        ->and(Text::plain("   \n\n  ", 158))->toBeNull();
});

it('truncates the description it reads from a body', function () {
    expect(Text::plain('The quick brown fox jumps over the lazy dog', 20))
        ->toBe('The quick brown…');
});
