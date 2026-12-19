<?php

namespace App\Enums;

enum PostponementStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'مستني الرد',
            self::Accepted => 'اتقبل',
            self::Rejected => 'اترفض',
        };
    }
}
