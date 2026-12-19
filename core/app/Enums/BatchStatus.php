<?php

namespace App\Enums;

enum BatchStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'مستنية التأكيد',
            self::Confirmed => 'مؤكدة',
            self::Finished => 'خلصت',
        };
    }
}
