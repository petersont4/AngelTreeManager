<?php

namespace App\Filament\Forms;

use Filament\Forms\Components\TextInput;
use Illuminate\Support\Str;

/** The boxes of an address, the same on every form. The first one, with the suggestions, is AddressInput. */
class AddressFields
{
    public static function address2(): TextInput
    {
        return TextInput::make('address_2')
            ->label('Address 2')
            ->maxLength(255);
    }

    public static function city(): TextInput
    {
        return TextInput::make('city')
            ->maxLength(255);
    }

    public static function state(): TextInput
    {
        return TextInput::make('state')
            ->placeholder('Two letters')
            ->alpha()
            ->length(2)
            ->dehydrateStateUsing(fn (?string $state) => $state === null ? null : Str::upper($state));
    }

    public static function zip(): TextInput
    {
        return TextInput::make('zip')
            ->maxLength(10);
    }
}
