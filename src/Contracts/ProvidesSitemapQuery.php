<?php

namespace Bubmap\Seo\Contracts;

use Illuminate\Database\Eloquent\Builder;

/**
 * The rows a crawler may be pointed at, answered by the host model.
 *
 * Indexability alone cannot say whether a page exists: a draft record answers
 * its facts just like a published one. So a subject that knows the difference
 * narrows the query here, and the package still lets each row's own facts
 * decide whether it belongs in the sitemap. A subject that does not answer
 * this contract is read in full.
 */
interface ProvidesSitemapQuery
{
    /**
     * The records whose pages are publicly reachable.
     *
     * Anything the query eager loads is already in place when the package asks
     * each row for its facts, so a large library is read in batches rather
     * than one query per record.
     */
    public function sitemapQuery(): Builder;
}
