<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** What the tag tells donors to shop for. */
enum Gender: string implements HasLabel
{
    case Girl = 'girl';
    case Boy = 'boy';
    case NotSpecified = 'not-specified';

    public function getLabel(): string
    {
        return match ($this) {
            self::Girl => 'Girl',
            self::Boy => 'Boy',
            self::NotSpecified => 'Not specified',
        };
    }
}
