<?php

namespace App\Support;

use App\Models\Country;
use Illuminate\Validation\Validator;

class CountryPhoneCode
{
    /** adds an error when the sent country_code is not the phone code of the chosen country */
    public static function check(Validator $v, string $idKey, string $codeKey, mixed $countryId, mixed $code): void
    {
        if ($v->errors()->has($idKey) || $v->errors()->has($codeKey) || ! $countryId) {
            return;
        }
        $country = Country::find($countryId);
        if ($country && trim((string) $code) !== $country->phone_code) {
            $v->errors()->add($codeKey, 'كود الدولة لازم يطابق الدولة المختارة ('.$country->phone_code.').');
        }
    }
}
