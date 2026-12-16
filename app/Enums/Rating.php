<?php

namespace App\Enums;

enum Rating: string
{
    case Excellent = 'excellent';
    case VeryGood = 'very_good';
    case Good = 'good';
    case Repeat = 'repeat';

    public function label(): string
    {
        return match ($this) {
            self::Excellent => 'ممتاز',
            self::VeryGood => 'جيد جدًا',
            self::Good => 'جيد',
            self::Repeat => 'يعيد',
        };
    }
}
