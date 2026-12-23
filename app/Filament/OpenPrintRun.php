<?php

namespace App\Filament;

use App\Models\PrintRun;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Js;
use Livewire\Component;

/**
 * Opens the sheets of a new print run in a new tab.
 *
 * The run is saved on the server first, and some browsers block a tab that
 * opens that long after the click. So there is always a button to open it too.
 */
class OpenPrintRun
{
    public static function inNewTab(PrintRun $run, Component $livewire): void
    {
        $url = route('filament.admin.print-runs.sheets', $run);

        Notification::make()
            ->success()
            ->title('Ready to print')
            ->body('The pages open in a new tab. If you don\'t see it, use this button.')
            ->actions([
                Action::make('open')
                    ->label('Open the pages')
                    ->button()
                    ->url($url)
                    ->openUrlInNewTab(),
            ])
            ->persistent()
            ->send();

        $livewire->js('window.open('.Js::from($url).', "_blank")');
    }
}
