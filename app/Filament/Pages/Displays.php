<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** The one menu item for every full-screen display. Here people choose which one to open. */
class Displays extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTv;

    /** Below the daily work, above "Site setup". */
    protected static ?int $navigationSort = 100;

    protected ?string $subheading = 'Choose the display to show on this screen. It opens in a new tab.';

    protected string $view = 'displays';

    public static function canAccess(): bool
    {
        return self::displays() !== [];
    }

    protected function getViewData(): array
    {
        return ['displays' => self::displays()];
    }

    /**
     * The displays this person may see. To add one, add a line here.
     *
     * @return list<array{label: string, description: string, icon: Heroicon, url: string}>
     */
    private static function displays(): array
    {
        $displays = [
            [Permission::ViewWarehouseDisplay, 'Warehouse display', 'Which bags to bring out, and who is checked in', Heroicon::OutlinedShoppingBag, route('filament.admin.warehouse-display')],
            [Permission::ViewWaitingRoomDisplay, 'Waiting room display', 'The households that were called, next to the videos', Heroicon::OutlinedUserGroup, route('filament.admin.waiting-room-display')],
        ];

        return collect($displays)
            ->filter(fn (array $display) => auth()->user()->can($display[0]->value))
            ->map(fn (array $display) => array_combine(['label', 'description', 'icon', 'url'], array_slice($display, 1)))
            ->values()
            ->all();
    }
}
