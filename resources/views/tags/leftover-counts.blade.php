{{-- Part of the LeftoverTags page: what is known about the tags of the chosen location. --}}
@use(Illuminate\Support\Number)

<div style="display: grid; gap: .75rem">
    @foreach (array_filter(['Gift tags' => $giftTags, 'Forgotten Angel tags' => $forgottenAngelTags], fn ($counts) => $counts?->sent) as $kind => $counts)
        <p style="display: flex; flex-wrap: wrap; gap: .25rem 1.5rem">
            <strong>{{ $kind }}</strong>
            <span>Sent here: {{ Number::format($counts->sent) }}</span>
            <span>Came back: {{ Number::format($counts->returned) }}</span>
            <span>Left over: {{ Number::format($counts->notTaken) }}</span>
            <span>Taken: {{ $finish ? Number::format($counts->taken()) : 'not known until this location is finished' }}</span>
        </p>
    @endforeach

    @if ($finish)
        <x-filament::callout
            color="success"
            icon="heroicon-o-check-circle"
            heading="This location is finished"
            :description="'Marked '.$finish->finished_at->format('M j, g:i A').', by '.$finish->finishedBy->name.'. Sending more tags here opens it again.'"
        />
    @endif
</div>
