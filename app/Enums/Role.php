<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Teacher = 'teacher';
    case Student = 'student';
    case Guardian = 'guardian';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'سوبر أدمن',
            self::Admin => 'أدمن',
            self::Teacher => 'معلم',
            self::Student => 'طالب',
            self::Guardian => 'ولي أمر',
        };
    }
}
