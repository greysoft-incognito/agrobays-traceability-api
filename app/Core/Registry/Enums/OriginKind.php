<?php

namespace App\Core\Registry\Enums;

enum OriginKind: string
{
    case POINT = 'point';
    case POLYGON = 'polygon';
    case FACILITY = 'facility';

    public function geometryType(): string
    {
        return $this === self::POLYGON ? 'Polygon' : 'Point';
    }
}
