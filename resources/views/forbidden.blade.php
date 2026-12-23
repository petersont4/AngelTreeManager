{{-- Shown instead of a page this person may not open. See App\Exceptions\ForbiddenPage. --}}

{{-- Livewire only adds these by itself to pages that opened normally. Without them the menu does not work. --}}
@push('styles')
    @livewireStyles
@endpush
@push('scripts')
    @livewireScripts
@endpush

<x-filament-panels::layout>
    <div style="padding-block: 2rem">
        <x-filament::empty-state icon="heroicon-o-lock-closed" heading-tag="h1">
            <x-slot name="heading">You can't open this page</x-slot>
            <x-slot name="description">
                Your permission level doesn't include it, or it can no longer be changed.
                If you need it, ask an administrator.
            </x-slot>
            {{-- Everyone who can log in can open the homepage. It sends the account of a TV to its screen. --}}
            <x-slot name="footer">
                <x-filament::button tag="a" :href="filament()->getUrl()">Go to the homepage</x-filament::button>
            </x-slot>
        </x-filament::empty-state>
    </div>
</x-filament-panels::layout>
