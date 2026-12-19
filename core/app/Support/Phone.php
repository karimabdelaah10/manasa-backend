<?php

namespace App\Support;

use App\Models\Country;

/**
 * One rule for every phone in the system (applications, login, dashboard, "is this phone free"):
 * the national number, Latin digits only, no leading zeros. The country code is kept in its own column,
 * so 01011112222 and 1011112222 with +20 are the same person.
 */
class Phone
{
    /**
     * the national number: digits only (Arabic-Indic digits turned into Latin), without leading zeros.
     * With a known country code, a number typed together with it is cut back to the national number:
     * +201011112222, 00201011112222 and 201011112222 with "+20" all give 1011112222.
     * Without a country code nothing is guessed.
     */
    public static function normalize(?string $phone, ?string $countryCode = null): string
    {
        $digits = self::digits($phone);
        $code = self::digits($countryCode);

        if ($code !== '') {
            $length = self::nationalLength($code);
            foreach (['00'.$code, $code] as $prefix) {
                if (! str_starts_with($digits, $prefix) || strlen($digits) <= strlen($prefix)) {
                    continue;
                }
                $rest = substr($digits, strlen($prefix));
                // the code is cut only when what is left is a full national number: 2012345678 with +20 is a
                // 10-digit Egyptian number that happens to start with 20, 201011112222 is the code plus the number
                if ($length === null || strlen(ltrim($rest, '0')) === $length) {
                    $digits = $rest;
                    break;
                }
            }
        }

        return ltrim($digits, '0');
    }

    /** the national length set on the country with this phone code (digits only code, e.g. "20"); null when none is set */
    private static function nationalLength(string $code): ?int
    {
        $length = Country::where('phone_code', '+'.$code)->whereNotNull('phone_length')->value('phone_length');

        return $length === null ? null : (int) $length;
    }

    /** a country code in the stored shape: "+20" (also from "20", "0020" or " + 20 "); empty string when none is given */
    public static function countryCode(?string $code): string
    {
        $digits = self::digits($code);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        return $digits === '' ? '' : '+'.$digits;
    }

    /** digits only, nothing else touched (student numbers use this: a leading zero there would be real) */
    public static function digits(?string $value): string
    {
        $value = strtr((string) $value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        return preg_replace('/\D+/', '', $value) ?? '';
    }

    /** a dashboard search box: a phone-looking text is normalized the same way the stored phones are, a name is left alone */
    public static function searchTerm(string $q): string
    {
        return preg_match('/^[\d٠-٩+\s\-]+$/u', $q) ? (self::normalize($q) ?: $q) : $q;
    }
}
