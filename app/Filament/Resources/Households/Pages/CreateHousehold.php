<?php

namespace App\Filament\Resources\Households\Pages;

use App\Filament\Resources\Households\HouseholdResource;
use App\Filament\Resources\Households\Pages\Concerns\FinishesRegistration;
use App\Models\ProgramYear;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;

/** The interview. */
class CreateHousehold extends CreateRecord
{
    use FinishesRegistration;

    protected static string $resource = HouseholdResource::class;

    protected static ?string $title = 'Register a household';

    protected static bool $canCreateAnother = false;

    protected ?bool $hasUnsavedDataChangesAlert = true;

    public function getSubheading(): string|Htmlable|null
    {
        $year = ProgramYear::current();

        return match (true) {
            $year === null => null,
            today()->lt($year->registration_opens_on) => "Registration for {$year->year} opens on {$year->registration_opens_on->format('F j')}.",
            today()->gt($year->registration_closes_on) => "Registration for {$year->year} closed on {$year->registration_closes_on->format('F j')}.",
            default => null,
        };
    }

    public function finish(): void
    {
        $this->finishing = true;

        try {
            $this->create();
        } finally {
            $this->finishing = false;
        }
    }

    /** The form starts with one child, empty except for the guardian's last name. Leave it out if the interview stops before the children. */
    protected function beforeValidate(): void
    {
        if ($this->finishing) {
            return;
        }

        $this->data['children'] = array_filter(
            $this->data['children'] ?? [],
            fn (array $child) => collect($child)
                ->reject(fn (mixed $answer, string $field) => $field === 'last_name' && $answer === $this->data['guardian_last_name'])
                ->flatten()->contains(fn (mixed $answer) => filled($answer)),
        );
    }

    protected function getSubmitFormLivewireMethodName(): string
    {
        return 'finish';
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction()->label('Finish registration'),
            Action::make('saveForLater')
                ->label('Save and finish later')
                ->color('gray')
                ->action('create'),
            $this->getCancelFormAction(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'program_year_id' => ProgramYear::current()->id];
    }

    protected function afterCreate(): void
    {
        $this->finishIfAsked($this->getRecord());
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->getRecord()->isComplete()
            ? null // The next screen says so.
            : "Saved as household {$this->getRecord()->full_number}, not finished yet";
    }
}
