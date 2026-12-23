<?php

namespace App\Filament\Resources\Tags\Actions;

use App\Models\Wish;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/** For a correction too small to print the tag again. */
class KeepPrintedTagAction
{
    public static function make(): Action
    {
        return Action::make('keepPrintedTag')
            ->label('No reprint needed')
            ->icon(Heroicon::OutlinedCheck)
            ->color('gray')
            ->authorize('print')
            // When someone also marked the tag, it does need a reprint.
            ->visible(fn (Wish $record) => $record->isOutdated() && $record->needsReprintStep() === null)
            ->requiresConfirmation()
            ->modalHeading(fn (Wish $record) => "Keep the printed tag for {$record->child->full_number}?")
            ->modalDescription(fn (Wish $record) => implode('; ', $record->changesSincePrinted()).'. Use this for a small correction that donors don\'t need to know about. If something else is changed later, the tag needs a reprint again.')
            ->modalSubmitActionLabel('Keep the printed tag')
            ->action(fn (Wish $record) => $record->acceptPrintedTag(auth()->user()))
            ->successNotificationTitle('The printed tag stays as it is');
    }
}
