{{-- The App\Filament\Pages\Homepage page. --}}
<x-filament-panels::page>
    <style>
        .home-buttons { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 17rem), 1fr)); }
        .home-button { display: flex; align-items: center; gap: 1rem; min-height: 5.5rem; padding: 1rem 1.25rem; border: 1px solid var(--gray-200); border-radius: .75rem; background-color: #fff; }
        .home-button:hover { border-color: var(--primary-600); background-color: var(--gray-50); }
        .home-button:focus-visible { outline: 2px solid var(--gray-600); outline-offset: 2px; }
        .home-button svg { flex: none; width: 2rem; height: 2rem; color: var(--primary-600); }
        .home-button strong { display: block; font-size: 1.125rem; line-height: 1.5rem; font-weight: 600; }
        .home-button small { display: block; font-size: .875rem; line-height: 1.25rem; color: var(--gray-600); }
        .dark .home-button { border-color: var(--gray-700); background-color: var(--gray-900); }
        .dark .home-button:hover { border-color: var(--primary-400); background-color: var(--gray-800); }
        .dark .home-button:focus-visible { outline-color: var(--gray-300); }
        .dark .home-button svg { color: var(--primary-400); }
        .dark .home-button small { color: var(--gray-400); }

        .home-button.home-register,
        .home-button.home-register:hover { grid-column: 1 / -1; min-height: 6.5rem; border-color: transparent; color: #fff; background-color: var(--primary-600); }
        .home-button.home-register:hover { background-color: var(--primary-700); }
        .home-button.home-register strong { font-size: 1.5rem; line-height: 2rem; }
        .home-button.home-register svg,
        .home-button.home-register small { color: #fff; }
        .home-button.home-register svg { width: 2.5rem; height: 2.5rem; }
    </style>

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
        <div class="home-buttons">
            @if ($registerUrl)
                <a href="{{ $registerUrl }}" class="home-button home-register">
                    <x-filament::icon icon="heroicon-o-user-plus" />
                    <span>
                        <strong>Register household</strong>
                        <small>Start a new interview</small>
                    </span>
                </a>
            @endif
            @foreach ($workflows as $workflow)
                <a href="{{ $workflow['url'] }}" class="home-button">
                    <x-filament::icon :icon="$workflow['icon']" />
                    <span>
                        <strong>{{ $workflow['label'] }}</strong>
                        <small>{{ $workflow['description'] }}</small>
                    </span>
                </a>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
