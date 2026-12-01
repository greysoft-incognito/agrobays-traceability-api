<?php

namespace App\Core\Access\Enums;

use App\Core\Tenancy\Models\Tenant;
use App\Models\User;

/**
 * How much a viewer may learn about the people and farms behind a batch.
 */
enum Disclosure: string
{
    /** Names and identities: members who manage the workspace. */
    case FULL = 'full';

    /** Pseudonyms only: other members, such as buyers and auditors. */
    case PSEUDONYMOUS = 'buyer';

    /** Anonymous storefront visitors: pseudonyms, and farm names the farm agreed to show. */
    case PUBLIC = 'public';

    public static function for(?User $user, ?Tenant $tenant, bool $restrict = false): self
    {
        if (! $user) {
            return self::PUBLIC;
        }

        return ! $restrict && $user->seesIdentitiesIn($tenant) ? self::FULL : self::PSEUDONYMOUS;
    }

    public function showsIdentities(): bool
    {
        return $this === self::FULL;
    }
}
