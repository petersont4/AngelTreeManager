<?php

namespace App\Filament\Resources\Households\Actions;

use App\Filament\Resources\Households\HouseholdResource;
use App\Models\Household;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/** Goes to the household's page and opens the camera there, until the household has its first appointment card. */
class ScanCard
{
    public static function make(): Action
    {
        return Action::make('scanCard')
            ->label('Scan appointment card')
            ->icon(Heroicon::OutlinedCamera)
            ->authorize('update')
            ->visible(fn (Household $record) => $record->isComplete() && $record->paperForms->isEmpty())
            ->url(fn (Household $record) => HouseholdResource::getUrl('view', ['record' => $record, 'scan' => 1]));
    }
}
