<?php

namespace App\Support;

/** Phone numbers, written as (555)555-0100. */
class Phone
{
    /** The number in our format. Anything that isn't a full 10-digit number stays as it was typed. */
    public static function format(?string $phone): ?string
    {
        // A 1 in front is the country code: no area code starts with 1.
        if (! preg_match('/^1?(\d{3})(\d{3})(\d{4})$/', self::digits($phone), $parts)) {
            return $phone;
        }

        return "({$parts[1]}){$parts[2]}-{$parts[3]}";
    }

    public static function digits(?string $phone): string
    {
        return preg_replace('/\D/', '', (string) $phone);
    }
}
