<?php

namespace Sunlit\Foundation\Sms;

use Illuminate\Support\Str;

/**
 * Phone numbers in E.164 form (+15551234567). Ten digits are taken as North American.
 */
final class PhoneNumber
{
    public static function normalize(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        $digits = (string) preg_replace('/\D+/', '', $phone);

        return match (true) {
            strlen($digits) === 10 && ! str_starts_with($phone, '+') => '+1'.$digits,
            strlen($digits) === 11 && str_starts_with($digits, '1') => '+'.$digits,
            strlen($digits) >= 8 && strlen($digits) <= 15 && str_starts_with($phone, '+') => '+'.$digits,
            default => null,
        };
    }

    /** For logs: +1555***4567. */
    public static function mask(string $phone): string
    {
        return Str::mask($phone, '*', 5, -4);
    }
}
