<?php

namespace App\Support;

final class PhoneNumber
{
    public static function normalize(string $phone): string
    {
        $phone = trim($phone);
        $hasLeadingPlus = str_starts_with($phone, '+');
        $digits = preg_replace('/\D/u', '', $phone) ?? '';

        return ($hasLeadingPlus ? '+' : '').$digits;
    }
}
