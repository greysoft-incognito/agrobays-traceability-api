<?php

namespace App\Core\Registry\Enums;

enum CaptureMethod: string
{
    case GPS = 'gps';
    case MAP_DRAWN = 'map_drawn';
    case IMPORTED = 'imported';
}
