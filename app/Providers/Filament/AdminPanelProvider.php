<?php

namespace App\Providers\Filament;

use App\Enums\ColorScheme;
use App\Enums\Permission;
use App\Filament\Auth\Login;
use App\Filament\InitialsAvatarProvider;
use App\Filament\Pages\Colors;
use App\Filament\TopSearch;
use App\Http\Controllers\AddressSuggestionsController;
use App\Http\Controllers\BlankFormsController;
use App\Http\Controllers\TagSheetController;
use App\Livewire\ScanToFind;
use App\Models\PrintRun;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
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
            ->profile()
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
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn () => Livewire::mount(ScanToFind::class, key: 'scan-to-find'))
            ->renderHook(PanelsRenderHook::FOOTER, fn () => view('footer'))
            ->userMenuItems([
                Action::make('colors')
                    ->label('Colors')
                    ->icon(Heroicon::OutlinedSwatch)
                    ->url(fn () => Colors::getUrl()),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            // Pages with their own layout that still need a login. Named filament.admin.<name>.
            ->authenticatedRoutes(function () {
                Route::get('/address-suggestions', AddressSuggestionsController::class)
                    ->middleware('throttle:60,1')
                    ->name('address-suggestions');
                Route::post('/families/blank-forms', [BlankFormsController::class, 'store'])
                    ->can(Permission::ManageFamilies->value)
                    ->name('families.blank-forms.store');
                Route::get('/families/blank-forms/{batch}', [BlankFormsController::class, 'show'])
                    ->can(Permission::ManageFamilies->value)
                    ->name('families.blank-forms');
                Route::get('/tags/test-sheet', [TagSheetController::class, 'test'])
                    ->can('create', PrintRun::class)
                    ->name('tags.test-sheet');
                Route::get('/print-log/{printRun}/sheets', [TagSheetController::class, 'show'])
                    ->can('update', 'printRun')
                    ->name('print-runs.sheets');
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
