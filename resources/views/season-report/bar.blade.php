{{-- One bar of a chart, with the total at its end. Needs $parts, and $longest: the total that would fill the whole width. --}}
@php
    $total = array_sum(array_column($parts, 'count'));
    $parts = array_filter($parts, fn (array $part) => $part['count'] > 0);
@endphp
<div class="report-bar">
    <div style="width: {{ $longest > 0 ? round($total / $longest * 100, 2) : 0 }}%">
        @foreach ($parts as $part)
            @php
                $count = Illuminate\Support\Number::format($part['count']);
                $text = "{$part['label']}: {$count} (".App\Filament\Pages\SeasonReport::percent($part['count'], $total).')';
            @endphp
            <span
                class="report-{{ $part['color'] }}"
                style="flex-grow: {{ $part['count'] }}"
                role="img"
                tabindex="0"
                aria-label="{{ $text }}"
                x-tooltip="{ content: @js($text), theme: $store.theme }"
            >
                {{-- Left out where the part is too narrow for it. It is in the tooltip and the table too. --}}
                @if ($part['count'] / $longest >= .08)
                    {{ $count }}
                @endif
            </span>
        @endforeach
    </div>
    <strong>{{ Illuminate\Support\Number::format($total) }}</strong>
</div>
