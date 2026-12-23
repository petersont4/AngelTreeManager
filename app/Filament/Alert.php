<?php

namespace App\Filament;

use App\Enums\Permission;
use App\Filament\Pages\BagReady;
use App\Filament\Resources\Households\HouseholdResource;
use App\Filament\Resources\ProgramYears\ProgramYearResource;
use App\Models\Household;
use App\Models\ProgramYear;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Tells the people who can do something about it that something needs attention.
 * It goes in the list behind the bell, whatever page they are on.
 *
 * Alerts show household numbers but no names, because not everyone who gets one may see names.
 */
class Alert
{
    /** For the people who fill the bags. */
    public static function calledUpWithoutBag(Household $household): void
    {
        $missing = $household->missingWishes()->count();

        self::send(
            Permission::MarkBagsReady,
            "Household {$household->full_number} was called up, but its bag isn't ready",
            match ($missing) {
                0 => 'No gift is missing, but nobody has marked the bag ready.',
                1 => 'One gift is missing.',
                default => "{$missing} gifts are missing.",
            },
            'Open Bag ready',
            BagReady::getUrl(isAbsolute: false),
        );
    }

    /** For the people who can add pickup hours. */
    public static function noPickupTimesLeft(Household $household, User $toldAlready): void
    {
        self::send(
            Permission::ManageProgramYears,
            "There was no pickup time left for household {$household->full_number}",
            'Its registration is saved as unfinished. Add pickup hours, then finish it.',
            'Open the yearly setup',
            ProgramYearResource::getUrl('edit', ['record' => $household->programYear], isAbsolute: false),
            except: $toldAlready,
        );
    }

    /** For the people who can give households a new time. */
    public static function pickupHoursChanged(ProgramYear $year): void
    {
        $count = $year->households()->outsidePickupHours($year)->count();

        self::send(
            Permission::ManageHouseholds,
            $count === 1 ? 'One household needs a new pickup time' : "{$count} households need a new pickup time",
            'The pickup hours changed, and '.($count === 1 ? 'its time is' : 'their times are').' no longer in them.',
            $count === 1 ? 'Show the household' : 'Show the households',
            HouseholdResource::getUrl('index', ['filters' => ['needs_new_pickup_time' => ['isActive' => true]]], isAbsolute: false),
        );
    }

    private static function send(Permission $permission, string $title, string $body, string $button, string $url, ?User $except = null): void
    {
        $alert = Notification::make()
            ->warning()
            ->title($title)
            ->body($body)
            ->actions([
                Action::make('open')->label($button)->button()->url($url)->markAsRead(),
            ]);

        User::query()
            ->permission($permission->value)
            ->where('is_active', true)
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->get()
            // Not sendToDatabase(): that needs a queue worker, and the server doesn't run one.
            ->each(fn (User $user) => $user->notifyNow($alert->toDatabase()));
    }
}
