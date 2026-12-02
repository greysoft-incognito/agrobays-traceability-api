<?php

namespace App\Enums;

/**
 * How a sign-up invite reaches people: one email address, or a code shared with several.
 */
enum InviteKind: string
{
    case EMAIL = 'email';
    case CODE = 'code';
}
