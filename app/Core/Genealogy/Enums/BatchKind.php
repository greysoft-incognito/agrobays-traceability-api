<?php

namespace App\Core\Genealogy\Enums;

enum BatchKind: string
{
    case HARVEST = 'harvest';
    case LOT = 'lot';
    case GRADED = 'graded';
    case CRATE = 'crate';

    public function stage(): string
    {
        return match ($this) {
            self::HARVEST => 'harvest',
            self::LOT => 'aggregation',
            self::GRADED => 'processing',
            self::CRATE => 'distribution',
        };
    }
}
