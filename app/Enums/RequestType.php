<?php

namespace App\Enums;

enum RequestType: string
{
    case Student = 'student';
    case Teacher = 'teacher';

    public function label(): string
    {
        return $this === self::Student ? 'طالب' : 'معلم';
    }

    public function prefix(): string
    {
        return $this === self::Student ? 'S' : 'T';
    }
}
