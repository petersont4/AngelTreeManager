{{-- Part of the UpNext page: every family that is called up, with a button to its own page. --}}
<div style="display: flex; flex-wrap: wrap; gap: .75rem">
    @foreach ($this->calledUp as $family)
        <x-filament::button
            tag="a"
            color="gray"
            :icon="$family->isPickupIdChecked() ? 'heroicon-o-check-circle' : null"
            :href="\App\Filament\Pages\PickUpBag::getUrl(['family' => $family])"
            wire:key="called-{{ $family->id }}"
        >
            {{ $family->full_number }}, {{ $family->guardian_name }}, {{ $family->isPickupIdChecked() ? 'ID checked' : 'ID not checked yet' }}
        </x-filament::button>
    @endforeach
</div>
