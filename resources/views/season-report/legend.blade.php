{{-- What the colors of a chart mean. Needs $parts. A part that is nowhere in the chart is left out. --}}
<ul class="report-legend">
    @foreach ($parts as $part)
        @if ($part['count'] > 0)
            <li><span class="report-{{ $part['color'] }}"></span>{{ $part['label'] }}</li>
        @endif
    @endforeach
</ul>
