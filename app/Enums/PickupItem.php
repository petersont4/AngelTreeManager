<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What a household can get on pickup day: its bags, and the things that don't fit in one.
 *
 * To add one, add a case here and a column for it to the households table, see column().
 */
enum PickupItem: string implements HasLabel
{
    case Bag = 'bag';
    case Bike = 'bike';
    case Scooter = 'scooter';
    case LargeBox = 'large_box';

    /** The most of one item that can be entered, to stop a stuck button. */
    public const MOST = 20;

    public function getLabel(): string
    {
        return match ($this) {
            self::Bag => 'Bags',
            self::Bike => 'Bike',
            self::Scooter => 'Scooter',
            self::LargeBox => 'Large Box',
        };
    }

    /** The column on the households table that counts it. */
    public function column(): string
    {
        return "{$this->value}_count";
    }

    /** There is always a bag, because the bag tag is on it. */
    public function fewest(): int
    {
        return $this === self::Bag ? 1 : 0;
    }

    /** Such as "2 bags", "bike" or "2 bikes". Only bags say so when there is one. */
    public function describe(int $count): string
    {
        [$one, $more] = match ($this) {
            self::Bag => ['1 bag', 'bags'],
            self::Bike => ['bike', 'bikes'],
            self::Scooter => ['scooter', 'scooters'],
            self::LargeBox => ['large box', 'large boxes'],
        };

        return $count === 1 ? $one : "{$count} {$more}";
    }
}
