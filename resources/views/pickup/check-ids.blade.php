{{-- Part of the UpNext page: the families whose ID still has to be checked. --}}
<div class="up-next-families">
    @forelse ($this->calledUp->reject->isPickupIdChecked() as $family)
        <div wire:key="check-id-{{ $family->id }}">
            <div>
                <p class="up-next-name">{{ $family->guardian_name }}</p>
                <p>Family {{ $family->full_number }}, called at {{ $family->called_up_at->format('g:i A') }}</p>
            </div>
            <div>
                {{-- To put a family that didn't come up back on the waiting list. --}}
                <x-filament::button tag="a" size="xl" color="gray" :href="\App\Filament\Pages\PickUpBag::getUrl(['family' => $family])">Open</x-filament::button>
                <x-filament::button size="xl" icon="heroicon-o-check-circle" wire:click="markIdChecked({{ $family->id }})">ID checked</x-filament::button>
            </div>
        </div>
    @empty
        <p>Nobody is waiting for an ID check.</p>
    @endforelse

    <style>
        .up-next-families > div { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem 1.5rem; }
        .up-next-families > div + div { margin-top: 1.25rem; padding-top: 1.25rem; border-top: 1px solid var(--gray-300); }
        .dark .up-next-families > div + div { border-color: var(--gray-700); }
        .up-next-name { font-size: 2rem; line-height: 1.25; font-weight: 700; }
    </style>
</div>
