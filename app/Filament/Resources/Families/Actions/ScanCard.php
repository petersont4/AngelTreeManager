<?php

namespace App\Filament\Resources\Families\Actions;

use App\Filament\Resources\Families\FamilyResource;
use App\Models\Family;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/** Goes to the family's pickup details and opens the camera there, until the family has its first appointment card. */
class ScanCard
{
    public static function make(): Action
    {
        return Action::make('scanCard')
            ->label('Scan appointment card')
            ->icon(Heroicon::OutlinedCamera)
            ->authorize('update')
            ->visible(fn (Family $record) => $record->isComplete() && $record->paperForms->isEmpty())
            ->url(fn (Family $record) => FamilyResource::getUrl('pickup', ['record' => $record, 'scan' => 1]));
    }
}
