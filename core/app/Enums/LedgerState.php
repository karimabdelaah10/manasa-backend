<?php

namespace App\Enums;

enum LedgerState: string
{
    case Current = 'current';
    case Settled = 'settled';
    case Paid = 'paid';
}
