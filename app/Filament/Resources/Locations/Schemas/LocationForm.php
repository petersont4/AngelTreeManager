<?php

namespace App\Filament\Resources\Locations\Schemas;

use App\Filament\Forms\AddressFields;
use App\Filament\Forms\AddressInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LocationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema(self::fields()),
            ]);
    }

    /**
     * Also used by the "add a location" popup in the new year setup.
     *
     * @return array<Component>
     */
    public static function fields(): array
    {
        return [
            TextInput::make('name')
                ->required()
                ->maxLength(255)
                ->unique(table: 'locations', ignoreRecord: true)
                ->columnSpanFull(),
            AddressInput::make('address')
                ->columnSpanFull(),
            AddressFields::address2()
                ->placeholder('Suite, unit or floor')
                ->columnSpanFull(),
            Grid::make(['default' => 1, 'sm' => 3])
                ->columnSpanFull()
                ->schema([
                    AddressFields::city(),
                    AddressFields::state(),
                    AddressFields::zip(),
                ]),
            TextInput::make('contact_name')
                ->label('Contact person')
                ->maxLength(255),
            TextInput::make('phone')
                ->tel()
                ->maxLength(255),
            Textarea::make('notes')
                ->columnSpanFull(),
            Toggle::make('displays_tags')
                ->label('Tags are put out here')
                ->helperText('Turn this off for places that only accept returned gifts, such as your office.')
                ->default(true),
            Toggle::make('is_active')
                ->label('Active')
                ->helperText('Inactive locations are not offered when you set up a new year.')
                ->default(true),
        ];
    }
}
