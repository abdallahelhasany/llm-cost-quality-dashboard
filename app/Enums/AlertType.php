<?php

namespace App\Enums;

enum AlertType: string
{
    case Budget = 'budget';
    case QualityFloor = 'quality_floor';

    public function label(): string
    {
        return match ($this) {
            self::Budget => 'Daily budget',
            self::QualityFloor => 'Quality floor',
        };
    }
}
