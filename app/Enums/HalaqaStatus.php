<?php

namespace App\Enums;

enum HalaqaStatus: string
{
    case Scheduled = 'scheduled';
    case Held = 'held';
    case NotHeld = 'not_held';
    case TeacherAbsent = 'teacher_absent';
    case Postponed = 'postponed';
    case Cancelled = 'cancelled';
}
