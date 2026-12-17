<?php

namespace App\Actions\Registration;

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Validation\ValidationException;

class EnsurePhoneIsFree
{
    /** one account owner per country code + phone; children share it but carry a student number */
    public function __invoke(string $phone, string $field, ?string $countryCode = null): void
    {
        $code = Phone::countryCode($countryCode);
        $taken = User::where('phone', $phone)
            ->when($code !== '', fn ($q) => $q->where('country_code', $code))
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
