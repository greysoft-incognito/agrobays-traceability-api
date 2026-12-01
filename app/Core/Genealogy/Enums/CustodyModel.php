<?php

namespace App\Core\Genealogy\Enums;

enum CustodyModel: string
{
    case IDENTITY_PRESERVED = 'identity_preserved';
    case SEGREGATED = 'segregated';
    case MASS_BALANCE = 'mass_balance';
}
