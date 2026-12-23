<?php

namespace App\Filament;

use App\Enums\Permission;
use App\Filament\Pages\BagReady;
use App\Filament\Resources\Families\FamilyResource;
use App\Filament\Resources\ProgramYears\ProgramYearResource;
use App\Models\Family;
use App\Models\ProgramYear;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Tells the people who can do something about it that something needs attention.
 * It goes in the list behind the bell, whatever page they are on.
 *
 * Alerts show family numbers but no names, because not everyone who gets one may see names.
 */
class Alert
{
    /** For the people who fill the bags. */
    public static function calledUpWithoutBag(Family $family): void
    {
        $missing = $family->missingWishes()->count();

        self::send(
            Permission::MarkBagsReady,
            "Family {$family->full_number} was called up, but its bag isn't ready",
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
    public static function noPickupTimesLeft(Family $family, User $toldAlready): void
    {
        self::send(
            Permission::ManageProgramYears,
            "There was no pickup time left for family {$family->full_number}",
            'Its registration is saved as unfinished. Add pickup hours, then finish it.',
            'Open the yearly setup',
            ProgramYearResource::getUrl('edit', ['record' => $family->programYear], isAbsolute: false),
            except: $toldAlready,
        );
    }

    /** For the people who can give families a new time. */
    public static function pickupHoursChanged(ProgramYear $year): void
    {
        $count = $year->families()->outsidePickupHours($year)->count();

        self::send(
            Permission::ManageFamilies,
            $count === 1 ? 'One family needs a new pickup time' : "{$count} families need a new pickup time",
            'The pickup hours changed, and '.($count === 1 ? 'its time is' : 'their times are').' no longer in them.',
            $count === 1 ? 'Show the family' : 'Show the families',
            FamilyResource::getUrl('index', ['filters' => ['needs_new_pickup_time' => ['isActive' => true]]], isAbsolute: false),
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
