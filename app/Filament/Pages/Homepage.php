<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Filament\Resources\ForgottenAngels\ForgottenAngelResource;
use App\Filament\Resources\Households\HouseholdResource;
use App\Filament\Resources\ProgramYears\ProgramYearResource;
use App\Filament\Resources\Tags\TagResource;
use App\Models\Household;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;

/** Opens after login, with a button to start each kind of work. */
class Homepage extends Page
{
    protected static ?string $title = 'Home';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    /** Above the dashboard, which is -2. */
    protected static ?int $navigationSort = -3;

    protected string $view = 'homepage';

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    /** The account of a TV has nothing to do here, so it goes to its screen. */
    public function mount(): void
    {
        $display = match (auth()->user()->getAllPermissions()->pluck('name')->all()) {
            [Permission::ViewWarehouseDisplay->value] => 'filament.admin.warehouse-display',
            [Permission::ViewWaitingRoomDisplay->value] => 'filament.admin.waiting-room-display',
            default => null,
        };

        if ($display !== null) {
            $this->redirect(route($display));
        }
    }

    protected function getViewData(): array
    {
        return [
            'hasYear' => ProgramYear::current() !== null,
            'setUpYearUrl' => ProgramYearResource::canCreate() ? ProgramYearResource::getUrl('create') : null,
            'registerUrl' => HouseholdResource::canCreate() ? HouseholdResource::getUrl('create') : null,
            'workflows' => $this->workflows(),
        ];
    }

    /**
     * What this person can start, in the order of the season. To add a button, add a line here.
     *
     * @return list<array{label: string, description: string, icon: Heroicon, url: string}>
     */
    private function workflows(): array
    {
        $user = auth()->user();
        $canPrint = $user->can('create', PrintRun::class);

        // An "action" in the address opens that button's window on the page.
        $workflows = [
            [$user->can(Permission::ManageHouseholds->value), 'Print appointment cards', 'Blank cards to fill in at interviews', Heroicon::OutlinedDocumentText, HouseholdResource::getUrl(parameters: ['action' => 'blankForms'])],
            [$canPrint, 'Print gift tags', 'Choose a location and how many', Heroicon::OutlinedTag, TagResource::getUrl(parameters: ['action' => 'printPendingTags'])],
            [$canPrint, 'Print Forgotten Angel tags', 'For spare gifts, to use where something is missing', Heroicon::OutlinedSparkles, ForgottenAngelResource::getUrl(parameters: ['action' => 'printForgottenAngels'])],
            [ReceiveDonations::canAccess(), 'Receive donations', 'Scan the tags on gifts that come back', Heroicon::OutlinedGift, ReceiveDonations::getUrl()],
            [LeftoverTags::canAccess(), 'Leftover tags', 'Scan the tags nobody took, when a location is finished', Heroicon::OutlinedArchiveBox, LeftoverTags::getUrl()],
            [$canPrint && $user->can('viewAny', Household::class), 'Print bag tags', 'For every bag that has none yet', Heroicon::OutlinedPrinter, HouseholdResource::getUrl(parameters: ['action' => 'printNewBagTags'])],
            [BagReady::canAccess(), 'Bag ready', 'Scan a bag tag once the bag is packed', Heroicon::OutlinedShoppingBag, BagReady::getUrl()],
            [CheckIn::canAccess(), 'Check-in', 'Scan appointment cards and call the next number', Heroicon::OutlinedClipboardDocumentCheck, CheckIn::getUrl()],
            [UpNext::canAccess(), 'Up next', 'Check the ID of whoever was called', Heroicon::OutlinedIdentification, UpNext::getUrl()],
            [GiftCards::canAccess(), 'Gift cards', 'Give the gift card, and mark the bag as picked up', Heroicon::OutlinedCreditCard, GiftCards::getUrl()],
        ];

        return collect($workflows)
            ->filter(fn (array $workflow) => $workflow[0])
            ->map(fn (array $workflow) => array_combine(['label', 'description', 'icon', 'url'], array_slice($workflow, 1)))
            ->values()
            ->all();
    }
}
