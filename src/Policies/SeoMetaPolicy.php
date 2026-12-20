<?php

namespace Bubmap\Seo\Policies;

use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * Who may read or write an override.
 *
 * The permission name is config, so an app with its own vocabulary does not
 * have to adopt the package's. The account is asked through the authorizable
 * contract, so the package stays independent of the host's user model.
 */
class SeoMetaPolicy
{
    use HandlesAuthorization;

    public function manage(Authorizable $authUser): bool
    {
        return $authUser->can((string) config('seo.permissions.manage'));
    }
}
