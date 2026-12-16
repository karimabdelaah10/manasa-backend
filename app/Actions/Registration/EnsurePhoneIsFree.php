<?php

namespace App\Actions\Registration;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class EnsurePhoneIsFree
{
    /** one account owner per phone; children share it but carry a student number */
    public function __invoke(string $phone, string $field): void
    {
        $taken = User::where('phone', $phone)
            ->whereNull('student_number')
            ->where('status', '!=', UserStatus::Rejected)
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                $field => 'رقم الموبايل ده مسجّل قبل كده. سجّل دخول، أو استخدم رقم تاني.',
            ]);
        }
    }
}
