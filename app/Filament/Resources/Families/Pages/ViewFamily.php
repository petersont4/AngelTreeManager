<?php

namespace App\Filament\Resources\Families\Pages;

use App\Filament\Pages\PickUpBag;
use App\Filament\Resources\Families\Actions\ScanCard;
use App\Filament\Resources\Families\FamilyResource;
use App\Models\Family;
use App\Support\FamilyChanges;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewFamily extends ViewRecord
{
    protected static string $resource = FamilyResource::class;

    public function content(Schema $schema): Schema
    {
        return $schema
            ->record($this->getRecord())
            ->components([
                PickUpBag::savedSection()
                    ->visible($this->getRecord()->isPickedUp()),
                $this->getFormContentComponent(),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newPickupTime')
                ->label('Give a new pickup time')
                ->color('warning')
                ->authorize('update')
                ->visible(fn (Family $record) => $record->needsNewPickupTime())
                ->requiresConfirmation()
                ->modalDescription('The pickup hours have changed and no longer include this family\'s time. They will get the next open time, so let them know.')
                ->action(function (Family $record, Action $action) {
                    if (! FamilyChanges::record($record, fn () => $record->assignPickupTime())) {
                        $action->failure();

                        return;
                    }

                    $this->redirect(FamilyResource::getUrl('pickup', ['record' => $record]));
                })
                ->failureNotificationTitle('There are no open pickup times left'),
            Action::make('pickup')
                ->label('Pickup details')
                ->color('gray')
                ->visible(fn (Family $record) => $record->isComplete())
                ->url(fn (Family $record) => FamilyResource::getUrl('pickup', ['record' => $record])),
            ScanCard::make(),
            EditAction::make(),
        ];
    }
}
