<?php

namespace App\Providers;

use App\Filament\PopupNotification;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput\Actions\HidePasswordAction;
use Filament\Forms\Components\TextInput\Actions\ShowPasswordAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Popups that report a problem are kept in the list behind the bell.
        $this->app->bind(Notification::class, PopupNotification::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The main color can be red too, so a delete button also looks different: an outline and a trash can.
        // Edit buttons are gray, so they do not look like a warning.
        DeleteAction::configureUsing(fn (DeleteAction $action) => $action->outlined()->icon(Heroicon::OutlinedTrash));
        EditAction::configureUsing(fn (EditAction $action) => $action->color('gray'));

        // Tab goes from one password box to the next, past the eye buttons. They still work with a click or a tap.
        ShowPasswordAction::configureUsing(fn (ShowPasswordAction $action) => $action->extraAttributes(['tabindex' => '-1'], merge: true));
        HidePasswordAction::configureUsing(fn (HidePasswordAction $action) => $action->extraAttributes(['tabindex' => '-1'], merge: true));
    }
}
