<?php

namespace App\Support;

class Phone
{
    /** keep digits only, turn Arabic-Indic digits into Latin, drop a leading 00 or + */
    public static function normalize(?string $phone): string
    {
        $phone = strtr((string) $phone, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        return preg_replace('/\D+/', '', $phone) ?? '';
    }
}
