<?php

namespace Bubmap\Seo\Tests\Fixtures;

use Workbench\App\Models\Post;

/**
 * A second subject that answers for the same pages as the post.
 *
 * Two models may describe the same URL; the sitemap must name each address
 * once rather than hand a crawler a duplicate.
 */
class MirroredPost extends Post
{
    protected $table = 'posts';
}
