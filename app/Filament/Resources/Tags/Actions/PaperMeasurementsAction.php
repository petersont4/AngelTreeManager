<?php

namespace App\Filament\Resources\Tags\Actions;

use App\Models\PrintRun;
use App\Models\TagLayout;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/** Asks where the three tags are on the perforated paper. */
class PaperMeasurementsAction
{
    public static function make(): Action
    {
        return Action::make('paperMeasurements')
            ->label('Paper measurements')
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('gray')
            ->visible(fn () => auth()->user()->can('create', PrintRun::class))
            ->modalDescription('Measure the perforated paper in inches, then print a test sheet to check. This changes the paper for everyone.')
            ->fillForm(fn () => TagLayout::current()->attributesToArray())
            ->schema([
                Grid::make(2)
                    ->schema([
                        self::inches('width', 'Width of a tag', min: 2)
                            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                                $right = (float) $get('left') + PrintRun::TAGS_PER_SHEET * (float) $value + (PrintRun::TAGS_PER_SHEET - 1) * (float) $get('gap');

                                if (round($right, 3) > TagLayout::PAGE_WIDTH) {
                                    $fail('The three tags go past the right edge of the page.');
                                }
                            }),
                        self::inches('height', 'Height of a tag', min: 6)
                            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                                if ((float) $get('top') + (float) $value > TagLayout::PAGE_HEIGHT) {
                                    $fail('The tags go past the bottom of the page.');
                                }
                            }),
                        self::inches('top', 'Top of the page to the tags'),
                        self::inches('left', 'Left of the page to the first tag'),
                        self::inches('gap', 'Space between two tags'),
                    ]),
            ])
            ->modalSubmitActionLabel('Save')
            ->action(fn (array $data) => TagLayout::current()->fill($data)->save())
            ->successNotificationTitle('Saved. Print a test sheet to check it.');
    }

    private static function inches(string $name, string $label, float $min = 0): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->suffix('inches')
            ->required()
            ->numeric()
            ->step(0.001)
            ->minValue($min)
            ->maxValue(TagLayout::PAGE_HEIGHT);
    }
}
