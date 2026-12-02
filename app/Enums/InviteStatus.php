<?php

namespace App\Enums;

enum InviteStatus: string
{
    case ACTIVE = 'active';
    case USED = 'used';
    case EXPIRED = 'expired';
    case REVOKED = 'revoked';
}
