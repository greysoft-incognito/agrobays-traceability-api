<?php

namespace App\Core\Tenancy\Enums;

/**
 * The four access levels a member can hold inside a tenant, stored as spatie roles scoped to the tenant.
 */
enum AccessLevel: string
{
    case PRODUCER = 'producer';
    case CLIENT_ADMIN = 'client_admin';
    case BUYER_AUDITOR = 'buyer_auditor';
    case OPERATOR = 'operator';

    /**
     * Levels that may register and change actors, origins, sites and dictionary keys.
     *
     * @return array<int, self>
     */
    public static function registryManagers(): array
    {
        return [self::CLIENT_ADMIN, self::OPERATOR];
    }

    public function managesRegistry(): bool
    {
        return in_array($this, self::registryManagers(), true);
    }

    /**
     * Levels that may record events.
     *
     * @return array<int, self>
     */
    public static function capturers(): array
    {
        return [self::PRODUCER, self::CLIENT_ADMIN, self::OPERATOR];
    }

    /**
     * Whether personal details of actors are visible at this level.
     */
    public function seesIdentities(): bool
    {
        return $this->managesRegistry();
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
