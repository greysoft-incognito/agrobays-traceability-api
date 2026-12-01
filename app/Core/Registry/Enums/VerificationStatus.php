<?php

namespace App\Core\Registry\Enums;

enum VerificationStatus: string
{
    case UNVERIFIED = 'unverified';
    case VERIFIED = 'verified';
    case REJECTED = 'rejected';
}
