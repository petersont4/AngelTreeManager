<?php

namespace App\Filament\Resources\Households\Pages\Concerns;

use App\Filament\Alert;
use App\Filament\Resources\Households\HouseholdResource;
use App\Models\Household;
use Filament\Notifications\Notification;
use Livewire\Attributes\Locked;

/**
 * Shared by the pages with the interview form. An interview can be saved at any
 * point, but it can only be finished once every answer is there: HouseholdForm asks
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
    protected function finishIfAsked(Household $household): void
    {
        if (! $this->finishing || $household->isComplete()) {
            return;
        }

        $this->hasJustFinished = $household->complete();

        if (! $this->hasJustFinished) {
            Notification::make()
                ->danger()
                ->persistent()
                ->title('There are no open pickup times left')
                ->body("The interview of household {$household->full_number} is saved as unfinished. Add pickup hours in the yearly setup, then finish it.")
                ->send();

            Alert::noPickupTimesLeft($household, toldAlready: auth()->user());
        }
    }

    /** After finishing, show the household's page with the details that staff copy onto the household's appointment card. */
    protected function getRedirectUrl(): string
    {
        $household = $this->getRecord();

        return match (true) {
            $this->hasJustFinished => HouseholdResource::getUrl('view', ['record' => $household, 'registered' => 1]),
            $household->isComplete() => HouseholdResource::getUrl('view', ['record' => $household]),
            default => HouseholdResource::getUrl('index'),
        };
    }
}
