<?php

namespace App\Filament;

use App\Enums\ColorScheme;
use Filament\Forms\Components\Radio;
use Illuminate\Support\Js;

/**
 * A choice of colors that shows each one on the screen as soon as it is clicked, without saving it.
 *
 * Every color on the page comes from the --primary-* variables, so changing those
 * in the browser recolors everything.
 */
class ColorSchemeField
{
    public static function make(string $name): Radio
    {
        $shades = [];

        foreach (ColorScheme::cases() as $scheme) {
            $shades[$scheme->value] = $scheme->shades();
        }

        return Radio::make($name)
            ->options(ColorScheme::options())
            ->enum(ColorScheme::class)
            ->required()
            ->extraAttributes([
                'x-data' => '{
                    schemes: '.Js::from($shades).',
                    preview(scheme) {
                        for (const [shade, color] of Object.entries(this.schemes[scheme])) {
                            document.documentElement.style.setProperty(`--primary-${shade}`, color)
                        }
                    },
                }',
                'x-on:change' => 'preview($event.target.value)',
            ]);
    }
}
