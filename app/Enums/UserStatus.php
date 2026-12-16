<?php

namespace App\Enums;

enum UserStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'قيد المراجعة',
            self::Active => 'مفعّل',
            self::Suspended => 'موقوف',
            self::Rejected => 'مرفوض',
        };
    }
}
