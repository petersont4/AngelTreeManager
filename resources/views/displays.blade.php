{{-- The App\Filament\Pages\Displays page. --}}
<x-filament-panels::page>
    <x-big-buttons>
        @foreach ($displays as $display)
            <x-big-button :href="$display['url']" :icon="$display['icon']" :label="$display['label']" :description="$display['description']" target="_blank" />
        @endforeach
    </x-big-buttons>
</x-filament-panels::page>
