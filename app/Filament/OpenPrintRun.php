<?php

namespace App\Filament;

use App\Models\PrintRun;
use Illuminate\Support\Js;
use Livewire\Component;

/**
 * Opens the sheets of a new print run in a new tab.
 *
 * The run is saved on the server first, and some browsers block a tab that
 * opens that long after the click. Only the browser knows if that happened, so
 * it shows the notification with a button to open the sheets, not the server.
 */
class OpenPrintRun
{
    public static function inNewTab(PrintRun $run, Component $livewire): void
    {
        $livewire->js(self::script($run));
    }

    /** window.open() returns null when the browser blocks the tab. */
    public static function script(PrintRun $run): string
    {
        $url = Js::from(route('filament.admin.print-runs.sheets', $run));

        return <<<JS
            window.open({$url}, '_blank') || new FilamentNotification()
                .warning()
                .title('Your browser blocked the new tab')
                .body('Use this button to open the pages. To skip this step next time, allow pop-ups for this site.')
                .actions([
                    new FilamentNotificationAction('open')
                        .label('Open the pages')
                        .button()
                        .url({$url})
                        .openUrlInNewTab()
                        .close(),
                ])
                .persistent()
                .send()
            JS;
    }
}
