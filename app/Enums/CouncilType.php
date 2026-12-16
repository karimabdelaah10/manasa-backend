<?php

namespace App\Enums;

enum CouncilType: string
{
    case Individual = 'individual';
    case Group = 'group';

    public function label(): string
    {
        return match ($this) {
            self::Individual => 'فردي',
            self::Group => 'جماعي',
        };
    }
}
