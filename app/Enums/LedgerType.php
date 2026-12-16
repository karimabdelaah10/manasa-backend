<?php

namespace App\Enums;

enum LedgerType: string
{
    case Halaqa = 'halaqa';
    case Adjustment = 'adjustment';
    case Payout = 'payout';
}
