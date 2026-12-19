<?php

namespace App\Support;

use App\Models\User;

/** what goes into an audit row about a user: the fields that matter, never a password or its hash */
class UserSnapshot
{
    public static function of(User $user): array
    {
        return [
            'name' => $user->name,
            'phone' => $user->phone,
            'student_number' => $user->student_number,
            'country_id' => $user->country_id,
            'gender' => $user->gender,
            'email' => $user->email,
            'status' => $user->status?->value,
            'hourly_rate' => $user->hourly_rate,
        ];
    }
}
