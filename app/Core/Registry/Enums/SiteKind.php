<?php

namespace App\Core\Registry\Enums;

enum SiteKind: string
{
    case FARM = 'farm';
    case COLLECTION_POINT = 'collection_point';
    case COLD_ROOM = 'cold_room';
    case DEPOT = 'depot';
    case OFFICE = 'office';
}
