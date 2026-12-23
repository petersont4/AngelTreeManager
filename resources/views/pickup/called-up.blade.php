{{-- Part of the UpNext page. --}}
<div style="display: flex; flex-wrap: wrap; gap: .75rem">
    @foreach ($families as $family)
        <x-filament::button tag="a" color="gray" :href="\App\Filament\Pages\PickUpBag::getUrl(['family' => $family])" wire:key="called-{{ $family->id }}">
            {{ $family->full_number }}, {{ $family->guardian_name }}, called at {{ $family->called_up_at->format('g:i A') }}
        </x-filament::button>
    @endforeach
</div>
