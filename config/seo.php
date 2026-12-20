<?php

/*
 * Defaults, not the host's copy: publish the whole file
 * (`php artisan vendor:publish --tag=seo-config`) before overriding anything.
 * A published file is also the only source once `config:cache` runs, because
 * Laravel skips merging package config while the configuration is cached.
 * Merging is a shallow `array_merge`, so a host file that redefines one key of
 * `defaults` or `limits` drops that block's siblings.
 */
return [

    /*
     * The third and last layer of the fallback chain.
     *
     * A page's own seo_metas row wins, then whatever the model derives from its
     * facts, then these. They are placeholders on purpose: a package can neither
     * know a site's tagline nor ship its artwork, and reading env()/config()
     * from a config file breaks as soon as the host loads its own files in a
     * different order. So null carries the meaning instead:
     *
     *   title       — resolve from the host's application name
     *   description — draw no description tag
     *   image       — draw no og:image tag
     *   locale      — omit the WebSite node's inLanguage value
     *
     * The host's real values arrive with the config it publishes.
     */
    'defaults' => [
        'title' => null,
        'description' => null,
        'image' => null,
        'locale' => null,
        'twitter_card' => 'summary_large_image',
    ],

    /*
     * Hard limits applied after the chain resolves, in characters.
     *
     * Search results truncate around these numbers, so the builder cuts on a
     * word boundary instead of letting a snippet end mid-word.
     *
     * The title cap is the shorter of the two because a layout appends a site
     * suffix after the builder is done: sixty characters of title plus a
     * nine-character suffix is past the width a search result shows. A host
     * whose suffix runs longer publishes its own cap.
     */
    'limits' => [
        'title' => 51,
        'description' => 158,
    ],

    /*
     * The robot instructions an editor may pick from.
     *
     * Stored and rendered as the whole string, because the comma belongs to
     * the value rather than separating two options. The list lives here so a
     * host can admit directives the package does not know about
     * (`max-image-preview:large`, `noarchive`) without a code change.
     */
    'robots' => [
        'index,follow',
        'noindex,follow',
        'noindex,nofollow',
    ],

    /*
     * The curated models, keyed by a stable alias.
     *
     * Empty by default: which models are worth an override is a property of the
     * application, not of the package. The admin endpoints and the sitemap both
     * address a subject by its alias, so renaming a class never breaks a URL.
     */
    'subjects' => [],

    /*
     * Where the admin endpoints are served and who may reach them.
     *
     * The defaults only ask for a signed-in user; a host whose admin API is
     * role-gated tightens this list with the same middleware the rest of its
     * panel uses.
     */
    'middleware' => ['web', 'auth'],
    'path' => 'admin/api',
    'name_prefix' => 'admin.api.',

    /*
     * Which subjects belong in sitemap.xml, and how many URLs a shard carries.
     *
     * 5,000 is far below the 50,000 a sitemap allows, so a single shard can be
     * refreshed on its own. The built list is answered from cache for a while
     * because it is the whole library read through every page's own facts.
     */
    'sitemap' => [
        'subjects' => [],
        'per_page' => 5000,
        'ttl_hours' => 12,
    ],

    /*
     * The host's own JSON-LD nodes, added after the built-in ones.
     *
     * Each entry is a class implementing Bubmap\Seo\Contracts\JsonLdNode.
     * A package cannot know a host's record types, so the graph ships with the
     * site, page and breadcrumb nodes and the host supplies the rest.
     */
    'schema' => [
        'nodes' => [],
    ],

    /*
     * The permission an editor needs to write an override. Declared here, then
     * created and assigned by the host.
     */
    'permissions' => [
        'manage' => 'manage-seo',
    ],

];
