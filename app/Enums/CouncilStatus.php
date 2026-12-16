<?php

namespace App\Enums;

enum CouncilStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Ended = 'ended';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'شغّال',
            self::Paused => 'موقوف مؤقتًا',
            self::Ended => 'منتهي',
        };
    }
}
