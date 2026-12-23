<?php

namespace App\Enums;

use App\Models\SiteSetting;
use Filament\Support\Colors\Color;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * The colors people can choose from.
 *
 * To add one, add a case here with its shades. White text is shown on shades 600
 * and 700, so those must be dark enough to read it. ColorSchemeTest checks that.
 */
enum ColorScheme: string
{
    case Red = 'red';
    case Green = 'green';
    case Blue = 'blue';
    case Purple = 'purple';
    case Gray = 'gray';

    /** What the person using the site sees: their own choice, or else the site's default. */
    public static function current(): self
    {
        return auth()->user()?->color_scheme ?? SiteSetting::current()->color_scheme;
    }

    public function label(): string
    {
        return match ($this) {
            self::Red => 'Red and white',
            self::Green => 'Green and white',
            self::Blue => 'Blue and white',
            self::Purple => 'Purple and white',
            self::Gray => 'Gray and white',
        };
    }

    /**
     * The shades of the main color, from 50 (lightest) to 950 (darkest).
     *
     * @return array<int, string>
     */
    public function shades(): array
    {
        return match ($this) {
            // 500 is the Salvation Army's red. White text is hard to read on it, so
            // the top bar and buttons use the slightly darker 600.
            self::Red => array_replace(Color::Red, [
                500 => '#ef3e42',
                600 => '#d3242a',
                700 => '#b51d26',
            ]),
            // Green is lighter than the other colors, so its middle shades each move one darker.
            self::Green => array_replace(Color::Emerald, [
                500 => Color::Emerald[600],
                600 => Color::Emerald[700],
                700 => Color::Emerald[800],
            ]),
            self::Blue => Color::Blue,
            self::Purple => Color::Violet,
            self::Gray => Color::Slate,
        };
    }

    /**
     * Every choice by name, with a sample of its color.
     *
     * @return array<string, Htmlable>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $scheme) {
            $options[$scheme->value] = new HtmlString(
                '<span style="display: inline-block; width: 1.25rem; height: 1.25rem; margin-inline-end: .5rem; vertical-align: middle; border-radius: 9999px; background: '
                .$scheme->shades()[600].'"></span>'.e($scheme->label()),
            );
        }

        return $options;
    }
}
