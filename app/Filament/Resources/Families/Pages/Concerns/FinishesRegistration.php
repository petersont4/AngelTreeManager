<?php

namespace App\Filament\Resources\Families\Pages\Concerns;

use App\Filament\Alert;
use App\Filament\Resources\Families\FamilyResource;
use App\Models\Family;
use Filament\Notifications\Notification;
use Livewire\Attributes\Locked;

/**
 * Shared by the pages with the interview form. An interview can be saved at any
 * point, but it can only be finished once every answer is there: FamilyForm asks
 * isFinishing() whether to insist on them.
 */
trait FinishesRegistration
{
    /** Only true while the "Finish registration" button is being handled. */
    #[Locked]
    public bool $finishing = false;

    private bool $hasJustFinished = false;

    public function isFinishing(): bool
    {
        return $this->finishing;
    }

    /** Complete the registration if asked to, after the form has been saved. */
    protected function finishIfAsked(Family $family): void
    {
        if (! $this->finishing || $family->isComplete()) {
            return;
        }

        $this->hasJustFinished = $family->complete();

        if (! $this->hasJustFinished) {
            Notification::make()
                ->danger()
                ->persistent()
                ->title('There are no open pickup times left')
                ->body("The interview of family {$family->full_number} is saved as unfinished. Add pickup hours in the yearly setup, then finish it.")
                ->send();

            Alert::noPickupTimesLeft($family, toldAlready: auth()->user());
        }
    }

    /** After finishing, show the family's page with the details that staff copy onto the family's appointment card. */
    protected function getRedirectUrl(): string
    {
        $family = $this->getRecord();

        return match (true) {
            $this->hasJustFinished => FamilyResource::getUrl('view', ['record' => $family, 'registered' => 1]),
            $family->isComplete() => FamilyResource::getUrl('view', ['record' => $family]),
            default => FamilyResource::getUrl('index'),
        };
    }
}
