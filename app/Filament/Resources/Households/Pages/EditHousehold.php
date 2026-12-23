<?php

namespace App\Filament\Resources\Households\Pages;

use App\Filament\Resources\Households\HouseholdResource;
use App\Filament\Resources\Households\Pages\Concerns\FinishesRegistration;
use App\Support\HouseholdChanges;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditHousehold extends EditRecord
{
    use FinishesRegistration;

    protected static string $resource = HouseholdResource::class;

    protected ?bool $hasUnsavedDataChangesAlert = true;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription('Only delete an interview that was started by mistake. Its number will not be used again.'),
        ];
    }

    public function finish(): void
    {
        $this->finishing = true;

        try {
            $this->save();
        } finally {
            $this->finishing = false;
        }
    }

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        HouseholdChanges::record($this->getRecord(), fn () => parent::save($shouldRedirect, $shouldSendSavedNotification));
    }

    protected function getSubmitFormLivewireMethodName(): string
    {
        return 'finish';
    }

    protected function getFormActions(): array
    {
        $isComplete = $this->getRecord()->isComplete();

        return [
            $this->getSaveFormAction()->label($isComplete ? 'Save changes' : 'Finish registration'),
            Action::make('saveForLater')
                ->label('Save and finish later')
                ->color('gray')
                ->action('save')
                ->hidden($isComplete),
            $this->getCancelFormAction(),
        ];
    }

    /** A finished registration has to stay complete, whichever way it is saved. */
    protected function beforeValidate(): void
    {
        $this->finishing = $this->finishing || $this->getRecord()->isComplete();
    }

    protected function afterSave(): void
    {
        $this->finishIfAsked($this->getRecord());
    }
}
