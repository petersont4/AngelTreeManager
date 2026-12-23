<?php

namespace Tests\Unit;

use App\Enums\ColorScheme;
use Filament\Support\Colors\Color;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ColorSchemeTest extends TestCase
{
    /** @return array<string, array{ColorScheme}> */
    public static function schemes(): array
    {
        return array_column(array_map(fn (ColorScheme $scheme) => [$scheme->value, [$scheme]], ColorScheme::cases()), 1, 0);
    }

    #[DataProvider('schemes')]
    public function test_every_scheme_has_all_shades_and_readable_white_text(ColorScheme $scheme): void
    {
        $shades = $scheme->shades();

        $this->assertSame([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950], array_keys($shades));

        foreach ([600, 700, 800] as $shade) {
            $this->assertTrue(Color::isTextContrastRatioAccessible('#ffffff', $shades[$shade]), "White text is hard to read on {$shade}.");
        }
    }
}
