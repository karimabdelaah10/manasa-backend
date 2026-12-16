<?php

namespace App\Enums;

enum BatchStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Finished = 'finished';
}
