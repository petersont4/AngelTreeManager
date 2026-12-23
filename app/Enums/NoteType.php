<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Where a note was written. Add a case when another part of the program gets notes. */
enum NoteType: string implements HasLabel
{
    /** From the registration form, which has one for the household and one for each child. */
    case Registration = 'registration';

    /** Written by the system when a finished registration is changed. See App\Support\HouseholdChanges. */
    case Change = 'change';

    public function getLabel(): string
    {
        return match ($this) {
            self::Registration => 'Registration',
            self::Change => 'Change',
        };
    }
}
