<?php

namespace App\Providers\Filament;

use App\Enums\ColorScheme;
use App\Enums\Permission;
use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Filament\InitialsAvatarProvider;
use App\Filament\TopSearch;
use App\Http\Controllers\AddressSuggestionsController;
use App\Http\Controllers\BlankFormsController;
use App\Http\Controllers\TagSheetController;
use App\Http\Controllers\WaitingRoomDisplayController;
use App\Http\Controllers\WarehouseDisplayController;
use App\Livewire\ScanToFind;
use App\Models\PrintRun;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Facades\FilamentColor;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Livewire;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('')
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: false)
            ->strictAuthorization() // A model without a policy is an error, not open to everyone.
            ->databaseTransactions()
            // Saving a form goes back to the list, unless the page says otherwise.
            ->resourceCreatePageRedirect('index')
            ->resourceEditPageRedirect('index')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            // Worked out while the page is drawn, because it depends on who is logged in.
            ->bootUsing(fn () => FilamentColor::register(fn () => [
                'primary' => ColorScheme::current()->shades(),
            ]))
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn () => view('theme'))
            ->globalSearch(TopSearch::class)
            // The bell. App\Filament\Alert and App\Filament\PopupNotification decide what goes in its list.
            ->databaseNotifications()
            ->databaseNotificationsPollingInterval('15s')
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn () => Livewire::mount(ScanToFind::class, key: 'scan-to-find'))
            ->renderHook(PanelsRenderHook::FOOTER, fn () => view('footer'))
            // Closed until someone opens it. The browser remembers the last choice.
            ->navigationGroups([
                NavigationGroup::make('Site setup')
                    ->collapsed(),
            ])
            ->navigationItems([
                NavigationItem::make('Warehouse display')
                    ->icon(Heroicon::OutlinedTv)
                    ->sort(100)
                    ->url(fn () => route('filament.admin.warehouse-display'), shouldOpenInNewTab: true)
                    ->visible(fn () => auth()->user()->can(Permission::ViewWarehouseDisplay->value)),
                NavigationItem::make('Waiting room display')
                    ->icon(Heroicon::OutlinedTv)
                    ->sort(101)
                    ->url(fn () => route('filament.admin.waiting-room-display'), shouldOpenInNewTab: true)
                    ->visible(fn () => auth()->user()->can(Permission::ViewWaitingRoomDisplay->value)),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            // Pages with their own layout that still need a login. Named filament.admin.<name>.
            ->authenticatedRoutes(function () {
                // Colors used to be a page of its own.
                Route::redirect('/colors', '/profile');
                Route::get('/address-suggestions', AddressSuggestionsController::class)
                    ->name('address-suggestions');
                Route::post('/households/blank-forms', [BlankFormsController::class, 'store'])
                    ->can(Permission::ManageHouseholds->value)
                    ->name('households.blank-forms.store');
                Route::get('/households/blank-forms/{batch}', [BlankFormsController::class, 'show'])
                    ->can(Permission::ManageHouseholds->value)
                    ->name('households.blank-forms');
                Route::get('/tags/test-sheet', [TagSheetController::class, 'test'])
                    ->can('create', PrintRun::class)
                    ->name('tags.test-sheet');
                Route::get('/print-log/{printRun}/sheets', [TagSheetController::class, 'show'])
                    ->can('update', 'printRun')
                    ->name('print-runs.sheets');
                Route::get('/warehouse-display', WarehouseDisplayController::class)
                    ->can(Permission::ViewWarehouseDisplay->value)
                    ->name('warehouse-display');
                Route::get('/waiting-room-display', WaitingRoomDisplayController::class)
                    ->can(Permission::ViewWaitingRoomDisplay->value)
                    ->name('waiting-room-display');
            })
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
