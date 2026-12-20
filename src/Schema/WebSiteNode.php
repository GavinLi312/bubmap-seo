<?php

namespace Bubmap\Seo\Schema;

/**
 * The site itself, as a page describes it.
 *
 * Every other node points back here by `@id`, so the address is a fragment of
 * the homepage rather than a second name for the site. The name is the
 * application's own: a package cannot know a site's brand, and the host's
 * `app.name` is the one place it is stated.
 */
final class WebSiteNode
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $node = [
            '@type' => 'WebSite',
            '@id' => $this->url().'#website',
            'name' => (string) config('app.name'),
        ];

        // A site that publishes a locale says which one it speaks; a host that
        // publishes none has not answered, and an invented answer is worse than
        // no key at all.
        $locale = config('seo.defaults.locale');

        if (is_string($locale) && trim($locale) !== '') {
            $node['inLanguage'] = $locale;
        }

        return $node;
    }

    private function url(): string
    {
        return url('/');
    }
}
