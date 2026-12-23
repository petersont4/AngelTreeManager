{{-- Part of the BagReady page: how many bags the household has, and what doesn't fit in them. Every tap is saved. --}}
<div class="bag-contents">
    <style>
        .bag-contents { display: grid; gap: .75rem; max-width: 24rem; }
        .bag-contents > div { display: flex; align-items: center; gap: .75rem; }
        .bag-contents > div > span { flex: 1; font-weight: 600; }
        .bag-contents output { min-width: 2.5rem; text-align: center; font-size: 1.5rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .bag-contents .fi-btn { min-width: 3rem; min-height: 3rem; font-size: 1.5rem; line-height: 1; }
    </style>
    @foreach (\App\Enums\PickupItem::cases() as $item)
        @php($count = $household->{$item->column()})
        <div wire:key="{{ $item->value }}">
            <span>{{ $item->getLabel() }}</span>
            <x-filament::button
                color="gray"
                wire:click="changeItem('{{ $item->value }}', -1)"
                :disabled="$count <= $item->fewest()"
                aria-label="{{ $item->getLabel() }}: one less"
            >&minus;</x-filament::button>
            <output>{{ $count }}</output>
            <x-filament::button
                wire:click="changeItem('{{ $item->value }}', 1)"
                :disabled="$count >= \App\Enums\PickupItem::MOST"
                aria-label="{{ $item->getLabel() }}: one more"
            >+</x-filament::button>
        </div>
    @endforeach
    <p>The warehouse display shows: <strong>{{ $household->pickupItems() }}</strong></p>
</div>
