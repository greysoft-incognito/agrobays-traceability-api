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
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
