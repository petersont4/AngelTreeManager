<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Where a note was written. Add a case when another part of the program gets notes. */
enum NoteType: string implements HasLabel
{
    /** From the registration form, which has one for the family and one for each child. */
    case Registration = 'registration';

    public function getLabel(): string
    {
        return match ($this) {
            self::Registration => 'Registration',
        };
    }
}
