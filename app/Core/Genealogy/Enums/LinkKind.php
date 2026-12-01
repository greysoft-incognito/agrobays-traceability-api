<?php

namespace App\Core\Genealogy\Enums;

enum LinkKind: string
{
    case MERGE = 'merge';
    case SPLIT = 'split';
    case TRANSFORM = 'transform';
}
