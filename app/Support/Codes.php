<?php

namespace App\Support;

use App\Enums\RequestType;
use App\Models\RegistrationRequest;
use App\Models\User;

class Codes
{
    /** S-48213 for students, T-48213 for teachers; unique */
    public static function reference(RequestType $type): string
    {
        do {
            $ref = $type->prefix().'-'.random_int(10000, 99999);
        } while (RegistrationRequest::where('reference', $ref)->exists());

        return $ref;
    }

    /** the number a child types next to the shared family phone when signing in */
    public static function studentNumber(): string
    {
        do {
            $n = (string) random_int(100000, 999999);
        } while (User::where('student_number', $n)->exists());

        return $n;
    }
}
