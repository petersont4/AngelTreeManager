<?php

namespace App\Filament\Resources\ProgramYears\Pages;

use App\Filament\Alert;
use App\Filament\Resources\ProgramYears\ProgramYearResource;
use App\Models\ProgramYear;
use Filament\Resources\Pages\EditRecord;

class EditProgramYear extends EditRecord
{
    protected static string $resource = ProgramYearResource::class;

    /** @var array<int> The households whose pickup time was outside the pickup hours already, before saving. */
    private array $outsidePickupHours = [];

    protected function beforeSave(): void
    {
        $this->outsidePickupHours = $this->householdsOutsidePickupHours();
    }

    protected function afterSave(): void
    {
        if (array_diff($this->householdsOutsidePickupHours(), $this->outsidePickupHours) !== []) {
            Alert::pickupHoursChanged($this->year());
        }
    }

    /** @return array<int> */
    private function householdsOutsidePickupHours(): array
    {
        $year = $this->year();

        // Earlier years are history: nobody needs a new time there.
        return $year->is_current ? $year->households()->outsidePickupHours($year)->pluck('id')->all() : [];
    }

    /** As it is in the database now, because the form keeps the pickup days it loaded. */
    private function year(): ProgramYear
    {
        return $this->getRecord()->fresh();
    }
}
