{{-- The App\Filament\Pages\Homepage page. --}}
<x-filament-panels::page>
    @if (! $hasYear)
        <x-filament::empty-state icon="heroicon-o-calendar-days" heading="No program year is set up yet">
            <x-slot name="description">
                {{ $setUpYearUrl ? 'Set one up to start registering households.' : 'Ask an administrator to set one up.' }}
            </x-slot>
            @if ($setUpYearUrl)
                <x-slot name="footer">
                    <x-filament::button tag="a" :href="$setUpYearUrl">Set up a new year</x-filament::button>
                </x-slot>
            @endif
        </x-filament::empty-state>
    @elseif (! $registerUrl && ! $workflows)
        <x-filament::empty-state icon="heroicon-o-home" heading="Nothing to start here">
            <x-slot name="description">
                Use the menu to open the pages you have access to. If you need more, ask an administrator.
            </x-slot>
        </x-filament::empty-state>
    @else
        <x-big-buttons>
            @if ($registerUrl)
                <x-big-button :href="$registerUrl" icon="heroicon-o-user-plus" label="Register household" description="Start a new interview" class="big-button-main" />
            @endif
            @foreach ($workflows as $workflow)
                <x-big-button :href="$workflow['url']" :icon="$workflow['icon']" :label="$workflow['label']" :description="$workflow['description']" />
            @endforeach
        </x-big-buttons>
    @endif
</x-filament-panels::page>
