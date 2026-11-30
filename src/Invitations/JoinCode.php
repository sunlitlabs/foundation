<?php

namespace Sunlit\Foundation\Invitations;

use Closure;
use Illuminate\Support\Str;

/**
 * Join codes: short, shareable codes (and /join/{code} links and QR codes) that let people
 * into a tenant such as a homestead or campaign. Codes are upper case and compared that way.
 */
final class JoinCode
{
    /**
     * A new random code that $taken (fn (string $code): bool) says is not in use yet.
     *
     * @param  Closure(string): bool  $taken
     */
    public static function generate(Closure $taken, int $length = 8): string
    {
        do {
            $code = Str::upper(Str::random($length));
        } while ($taken($code));

        return $code;
    }

    public static function normalize(string $code): string
    {
        return Str::upper(trim($code));
    }

    /** The code out of whatever was pasted: the code itself, or a whole /join/{code} link. */
    public static function fromPasted(string $pasted, string $segment = 'join'): string
    {
        $pasted = trim($pasted);

        return self::normalize(preg_match('~/'.preg_quote($segment, '~').'/([A-Za-z0-9]+)~', $pasted, $match) ? $match[1] : $pasted);
    }
}
