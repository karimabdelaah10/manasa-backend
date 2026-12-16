<?php

namespace App\Enums;

enum Rating: string
{
    case Excellent = 'excellent';
    case VeryGood = 'very_good';
    case Good = 'good';
    case Repeat = 'repeat';
}
