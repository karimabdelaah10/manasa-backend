<?php

namespace App\Enums;

enum HalaqaStatus: string
{
    case Scheduled = 'scheduled';
    case Held = 'held';
    case NotHeld = 'not_held';
    case Postponed = 'postponed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'مجدولة',
            self::Held => 'اتعملت',
            self::NotHeld => 'ماتعملتش',
            self::Postponed => 'اتأجلت',
            self::Cancelled => 'ملغية',
        };
    }
}
