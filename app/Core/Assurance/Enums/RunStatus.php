<?php

namespace App\Core\Assurance\Enums;

enum RunStatus: string
{
    case MET = 'met';
    case GAPS = 'gaps';
}
