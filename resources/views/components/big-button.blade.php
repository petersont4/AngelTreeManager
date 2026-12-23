{{-- One link in <x-big-buttons>. --}}
@props(['href', 'icon', 'label', 'description'])

<a href="{{ $href }}" {{ $attributes->class('big-button') }}>
    <x-filament::icon :icon="$icon" />
    <span>
        <strong>{{ $label }}</strong>
        <small>{{ $description }}</small>
    </span>
</a>
