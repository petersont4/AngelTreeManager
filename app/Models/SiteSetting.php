<?php

namespace App\Models;

use App\Enums\ColorScheme;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Choices that apply to the whole site. There is one row, or none until someone
 * changes the starting values below.
 */
class SiteSetting extends Model
{
    protected $attributes = [
        'color_scheme' => ColorScheme::Red->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'color_scheme' => ColorScheme::class,
        ];
    }

    public static function current(): self
    {
        return self::query()->first() ?? new self;
    }

    /** Change the site's default colors. Everyone gets them, whatever they had picked before. */
    public function changeColorScheme(ColorScheme $scheme): void
    {
        DB::transaction(function () use ($scheme) {
            $this->color_scheme = $scheme;
            $this->save();

            User::query()->whereNotNull('color_scheme')->update(['color_scheme' => null]);
        });
    }
}
