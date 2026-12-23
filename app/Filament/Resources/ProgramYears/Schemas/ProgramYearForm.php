<?php

namespace App\Filament\Resources\ProgramYears\Schemas;

use App\Filament\Resources\Locations\Schemas\LocationForm;
use App\Models\Location;
use App\Models\ProgramYear;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * The questions about a program year. The setup wizard (CreateProgramYear) asks
 * them one step at a time; the edit page shows them all together.
 */
class ProgramYearForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Dates and ages')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema(self::dateFields()),
                Section::make('Pickup days')
                    ->columnSpanFull()
                    ->schema(self::pickupFields()),
                Section::make('Gift cards')
                    ->columnSpanFull()
                    ->schema(self::giftCardFields()),
                Section::make('Locations')
                    ->columnSpanFull()
                    ->schema(self::locationFields()),
            ]);
    }

    /** @return array<Component> */
    public static function dateFields(): array
    {
        return [
            TextInput::make('year')
                ->label('Which year is this for?')
                ->validationAttribute('year')
                ->helperText(fn (TextInput $component) => $component->isDisabled()
                    ? 'This cannot change any more, because households already have numbers that start with it.'
                    : 'The last two digits start every household number, such as 27001.')
                ->disabled(fn (?ProgramYear $record) => $record?->households()->exists() ?? false)
                ->required()
                ->integer()
                ->minValue(2020)
                ->maxValue(2099)
                ->unique(ignoreRecord: true)
                ->default(fn () => max(today()->year, ProgramYear::max('year') + 1))
                ->columnSpanFull(),
            DatePicker::make('registration_opens_on')
                ->label('When does household registration open?')
                ->validationAttribute('registration opening date')
                ->required(),
            DatePicker::make('registration_closes_on')
                ->label('When does household registration close?')
                ->validationAttribute('registration closing date')
                ->required()
                ->afterOrEqual('registration_opens_on'),
            DatePicker::make('return_deadline')
                ->label('When must donors return gifts by?')
                ->validationAttribute('return deadline')
                ->required()
                ->afterOrEqual('registration_opens_on'),
            TextInput::make('child_age_limit')
                ->label('What is the oldest a child can be?')
                ->validationAttribute('age limit')
                ->helperText('Staff are warned about older children, but can still register them. Leave blank for no limit.')
                ->suffix('years old')
                ->integer()
                ->minValue(0)
                ->maxValue(99)
                ->default(12),
        ];
    }

    /** @return array<Component> */
    public static function pickupFields(): array
    {
        return [
            Repeater::make('pickupDays')
                ->label('When can households pick up their gifts?')
                ->validationAttribute('pickup days')
                ->helperText('Add the same date twice if you close partway through the day.')
                ->relationship()
                ->columns(3)
                ->minItems(1)
                ->defaultItems(1)
                ->reorderable(false)
                ->addActionLabel('Add another pickup time')
                ->schema([
                    DatePicker::make('date')
                        ->required()
                        ->afterOrEqual(fn (Get $get) => $get('../../return_deadline'))
                        ->validationMessages([
                            'after_or_equal' => 'Pickup cannot be before the gift return deadline.',
                        ]),
                    TimePicker::make('opens_at')
                        ->label('From')
                        ->seconds(false)
                        ->required(),
                    TimePicker::make('closes_at')
                        ->label('Until')
                        ->seconds(false)
                        ->required()
                        ->after('opens_at'),
                ]),
            Grid::make(2)
                ->schema([
                    TextInput::make('appointment_minutes')
                        ->label('How long is each appointment?')
                        ->validationAttribute('appointment length')
                        ->suffix('minutes')
                        ->required()
                        ->integer()
                        ->minValue(1)
                        ->maxValue(240)
                        ->default(5),
                    TextInput::make('households_per_appointment')
                        ->label('How many households can come at the same time?')
                        ->validationAttribute('number of households')
                        ->suffix('households')
                        ->required()
                        ->integer()
                        ->minValue(1)
                        ->maxValue(500)
                        ->default(5),
                ]),
        ];
    }

    /** @return array<Component> */
    public static function giftCardFields(): array
    {
        return [
            Repeater::make('giftCardAmounts')
                ->label('How much is the gift card for each household size?')
                ->validationAttribute('gift card amounts')
                ->helperText('Household size counts everyone in the household, adults included. A size that isn\'t on the list gets the amount of the next smaller one, so the last line also covers bigger households. Leave the list empty if you don\'t give gift cards.')
                ->relationship()
                ->columns(['default' => 2])
                // Start from last year's amounts, since they are often the same.
                ->default(fn () => ProgramYear::query()->latest('year')->first()
                    ?->giftCardAmounts->map->only(['people', 'amount'])->all() ?? [])
                ->reorderable(false)
                ->addActionLabel('Add a household size')
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                    $sizes = array_column($value ?? [], 'people');

                    if ($sizes !== [] && ! in_array(1, array_map(intval(...), $sizes), true)) {
                        $fail('Add an amount for a household of 1, so that every household gets one.');
                    }
                })
                ->schema([
                    TextInput::make('people')
                        ->label('Household size')
                        ->validationAttribute('household size')
                        ->suffix('people')
                        ->required()
                        ->integer()
                        ->minValue(1)
                        ->maxValue(99)
                        ->distinct(),
                    TextInput::make('amount')
                        ->label('Gift card')
                        ->validationAttribute('gift card amount')
                        ->prefix('$')
                        ->required()
                        ->numeric()
                        ->rule('decimal:0,2')
                        ->minValue(1)
                        ->maxValue(9999),
                ]),
        ];
    }

    /** @return array<Component> */
    public static function locationFields(): array
    {
        return [
            Select::make('locations')
                ->label('Which locations are taking part?')
                ->validationAttribute('locations')
                ->helperText('Stores where tags are put out, and anywhere gifts can be returned.')
                ->relationship(
                    'locations',
                    'name',
                    // Keep showing a location this year already uses, even if it was made inactive since.
                    fn (Builder $query, ?ProgramYear $record) => $query->where(fn (Builder $query) => $query
                        ->where('locations.is_active', true)
                        ->when($record, fn (Builder $query) => $query
                            ->orWhereHas('programYears', fn (Builder $query) => $query->whereKey($record->getKey())))),
                )
                ->multiple()
                ->preload()
                ->required()
                // Start from last year's locations, since most stores come back.
                ->default(fn () => ProgramYear::query()->latest('year')->first()
                    ?->locations()->where('is_active', true)->pluck('locations.id')->all() ?? [])
                ->createOptionForm(auth()->user()?->can('create', Location::class) ? LocationForm::fields() : null)
                ->createOptionModalHeading('Add a location'),
        ];
    }
}
