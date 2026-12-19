<?php

namespace App\Support;

class GeneratedPassword
{
    /** letters and digits without look-alikes (no 0/O, 1/l/I): easy to read out over the phone */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function make(int $length = 12): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[random_int(0, $max)];
        }

        return $out;
    }
}
