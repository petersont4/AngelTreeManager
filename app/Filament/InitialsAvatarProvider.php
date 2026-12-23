<?php

namespace App\Filament;

use App\Enums\ColorScheme;
use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Draws a circle with the user's initials. Filament's default sends every
 * user's name to an outside website to do this.
 */
class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $initials = e(Str::initials(Filament::getNameForDefaultAvatar($record), capitalize: true));
        $color = Color::convertToHex(ColorScheme::current()->shades()[700]);

        $svg = <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">
                <rect width="64" height="64" fill="#fff"/>
                <text x="32" y="33" fill="{$color}" font-weight="bold" font-family="sans-serif" font-size="26" text-anchor="middle" dominant-baseline="central">{$initials}</text>
            </svg>
            SVG;

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
