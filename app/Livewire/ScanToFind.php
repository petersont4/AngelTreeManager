<?php

namespace App\Livewire;

use App\Filament\Resources\Families\FamilyResource;
use App\Filament\Resources\Tags\TagResource;
use App\Models\Family;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Wish;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** The camera button next to the search bar, on phones and tablets. Goes straight to what was scanned. */
class ScanToFind extends Component
{
    public function goToCode(string $code): void
    {
        $found = $this->findFamily($code) ?? $this->findTag($code);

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
            : FamilyResource::getUrl('view', ['record' => $found]));
    }

    public function render(): View
    {
        return view('livewire.scan-to-find');
    }

    /** By bag tag or appointment card. */
    private function findFamily(string $code): ?Family
    {
        return FamilyResource::canViewAny()
            ? ProgramYear::current()?->families()->whereCode($code)->first()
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
}
