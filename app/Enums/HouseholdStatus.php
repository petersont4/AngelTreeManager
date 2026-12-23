<?php

namespace App\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * How far along a household is. It is not stored: Household::status() works it out from
 * its dates, and Household::scopeWhereStatus() finds the households that have it.
 */
enum HouseholdStatus: string implements HasColor, HasIcon, HasLabel
{
    /** The interview was saved, but answers are missing. */
    case NotFinished = 'not_finished';

    /** The registration is finished. This says nothing about the pickup. */
    case Finished = 'finished';

    /** The household has its bag. */
    case PickedUp = 'picked_up';

    public function getLabel(): string
    {
        return match ($this) {
            self::NotFinished => 'Not finished',
            self::Finished => 'Finished',
            self::PickedUp => 'Picked up',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::NotFinished => 'warning',
            self::Finished => 'success',
            self::PickedUp => 'info',
        };
    }

    /** Only "Picked up" has one, so it also stands out without its color. */
    public function getIcon(): ?BackedEnum
    {
        return $this === self::PickedUp ? Heroicon::ShoppingBag : null;
    }
}
