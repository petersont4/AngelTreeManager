<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The measurements of the perforated tag paper, in inches. There is one row, or
 * none until someone changes the starting values below.
 */
#[Fillable(['top', 'left', 'width', 'height', 'gap'])]
class TagLayout extends Model
{
    public const PAGE_WIDTH = 8.5;

    public const PAGE_HEIGHT = 14;

    /** Three long, narrow tags side by side that fill a legal sheet. */
    protected $attributes = [
        'top' => 0,
        'left' => 0,
        'width' => 2.833,
        'height' => 14,
        'gap' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'top' => 'float',
            'left' => 'float',
            'width' => 'float',
            'height' => 'float',
            'gap' => 'float',
        ];
    }

    public static function current(): self
    {
        return self::query()->first() ?? new self;
    }

    /** How far the given tag on a sheet, counting from 0, is from the left of the page. */
    public function leftOf(int $index): float
    {
        return $this->left + $index * ($this->width + $this->gap);
    }
}
