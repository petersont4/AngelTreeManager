<?php

namespace App\Livewire;

use App\Filament\Resources\ForgottenAngels\ForgottenAngelResource;
use App\Filament\Resources\Households\HouseholdResource;
use App\Filament\Resources\Tags\TagResource;
use App\Models\ForgottenAngel;
use App\Models\Household;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Wish;
use App\Support\Barcode;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

/** The camera button next to the search bar, on phones and tablets. Goes straight to what was scanned. */
class ScanToFind extends Component
{
    public function goToCode(string $code): void
    {
        if ($this->findForgottenAngel($code) !== null) {
            $this->redirect(ForgottenAngelResource::getUrl(parameters: ['search' => Barcode::plain($code)]));

            return;
        }

        $found = $this->findHousehold($code) ?? $this->findTag($code);

        // The same answer for a code that does not exist and one this person may not see.
        if ($found === null) {
            Notification::make()
                ->warning()
                ->title('Nothing was found for that code')
                ->send();

            return;
        }

        if ($why = PrintRun::whyOutdated($found, $code)) {
            Notification::make()->warning()->title($why)->persistent()->send();
        }

        $this->redirect($found instanceof Wish
            ? TagResource::getGlobalSearchResultUrl($found)
            : HouseholdResource::getUrl('view', ['record' => $found]));
    }

    public function render(): View
    {
        return view('livewire.scan-to-find');
    }

    /** By bag tag or appointment card. */
    private function findHousehold(string $code): ?Household
    {
        return HouseholdResource::canViewAny()
            ? ProgramYear::current()?->households()->whereCode($code)->first()
            : null;
    }

    /** By gift tag. */
    private function findTag(string $code): ?Wish
    {
        $year = ProgramYear::current();

        return $year && TagResource::canViewAny()
            ? Wish::query()->forYear($year)->whereCode($code)->first()
            : null;
    }

    /** By the tag of a spare gift. */
    private function findForgottenAngel(string $code): ?ForgottenAngel
    {
        $year = ProgramYear::current();

        return $year && ForgottenAngelResource::canViewAny()
            ? ForgottenAngel::query()->forYear($year)->whereHas('tags', fn (Builder $query) => $query->whereCode($code))->first()
            : null;
    }
}
