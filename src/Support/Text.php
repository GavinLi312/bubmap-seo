<?php

namespace Bubmap\Seo\Support;

/**
 * The text operations every derived head needs.
 *
 * They are static and stateless so the model composing its own copy and the
 * builder cutting it to length use the same rules: a description cannot end
 * half-way through a word depending on who trimmed it.
 */
final class Text
{
    /**
     * Cut on a word boundary, leaving room for the ellipsis.
     *
     * Search results truncate around a fixed width, so a snippet has to end at
     * a space: "baby change tab…" reads as a typo, "baby change…" reads as
     * prose. Text that already fits is returned trimmed but otherwise
     * untouched, and a limit of zero or less means the host configured none.
     */
    public static function truncate(string $text, int $limit): string
    {
        $text = trim($text);

        if ($limit <= 0 || mb_strlen($text) <= $limit) {
            return $text;
        }

        // One character of the allowance belongs to the ellipsis itself.
        $cut = mb_substr($text, 0, $limit - 1);

        $space = mb_strrpos($cut, ' ');

        if ($space !== false) {
            $cut = mb_substr($cut, 0, $space);
        }

        $cut = rtrim($cut, " \t\n\r\0\x0B,;:.!?");

        return $cut.'…';
    }

    /**
     * Join the fragments that survived, once each.
     *
     * Facts arrive in pieces and half of them are missing on a real record, so
     * the composer passes every piece and lets this drop the empty ones: a
     * template that interpolated them would render "in , WA". A fragment that
     * repeats -- a facility named in two lists -- is said once.
     *
     * @param  array<int, string|null>  $parts
     */
    public static function sentence(array $parts, string $glue = ' '): string
    {
        $kept = [];

        foreach ($parts as $part) {
            $part = trim((string) $part);

            if ($part === '' || in_array($part, $kept, true)) {
                continue;
            }

            $kept[] = $part;
        }

        return implode($glue, $kept);
    }

    /**
     * A title that stays distinct among places sharing a name.
     *
     * "Baby Change Room" is a name ninety-nine rooms answer to, so the city
     * alone does not tell them apart. When a street is known it sits between
     * the name and the city; when it is not, the pair still reads as one place
     * rather than as a template with a hole in it.
     */
    public static function uniqueTitle(string $base, ?string $city, ?string $street): string
    {
        return self::sentence([$base, $street, $city], ' · ');
    }

    /**
     * The opening paragraph of a body, as a page description.
     *
     * A body is written as paragraphs separated by a blank line, and only the
     * first one is the summary a search result can quote: the rest is written
     * for a reader who already decided to stay. Line breaks inside a paragraph
     * are soft wrapping rather than content, so they collapse into one space.
     * An empty body answers null, which hands the field back to the next layer
     * of the chain instead of publishing an empty description.
     */
    public static function plain(?string $body, int $limit): ?string
    {
        $paragraphs = preg_split('/\R\s*\R/', trim((string) $body)) ?: [];

        $text = trim((string) preg_replace('/\s+/u', ' ', (string) ($paragraphs[0] ?? '')));

        return $text === '' ? null : self::truncate($text, $limit);
    }
}
