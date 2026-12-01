<?php

namespace App\Core\Access\Enums;

use App\Core\Tenancy\Enums\AccessLevel;

enum AccessChannel: string
{
    case PUBLIC = 'public';
    case BUYER = 'buyer';
    case ADMIN = 'admin';
    case OPERATOR = 'operator';
    case PRODUCER = 'producer';

    public static function fromLevel(?AccessLevel $level): self
    {
        return match ($level) {
            AccessLevel::CLIENT_ADMIN => self::ADMIN,
            AccessLevel::OPERATOR => self::OPERATOR,
            AccessLevel::PRODUCER => self::PRODUCER,
            AccessLevel::BUYER_AUDITOR, null => self::BUYER,
        };
    }
}
