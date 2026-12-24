{{-- Part of the LeftoverTags page: what is known about the tags of each location, and whether it is finished. --}}
@use(Illuminate\Support\Number)

<ul style="display: grid; gap: 1rem">
    @foreach ($this->locations as $location)
        @php($finish = $this->year->finishOf($location))
        <li wire:key="location-{{ $location->id }}" style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem 1.5rem">
            <div style="flex: 1 1 18rem">
                <p style="font-weight: 600">{{ $location->name }}</p>
                @foreach (array_filter(['Gift tags' => $giftTags->get($location->id), 'Forgotten Angel tags' => $forgottenAngelTags->get($location->id)]) as $kind => $counts)
                    <p>
                        {{ $kind }}: {{ Number::format($counts->sent) }} sent, {{ Number::format($counts->returned) }} came back,
                        {{ Number::format($counts->notTaken) }} left over{{ $finish ? ', '.Number::format($counts->taken()).' taken' : '' }}
                    </p>
                @endforeach
                @if ($finish)
                    <p>Finished {{ $finish->finished_at->format('M j, g:i A') }}, by {{ $finish->finishedBy->name }}</p>
                @endif
            </div>
            {{ $finish ? ($this->reopenAction)(['location' => $location->id]) : ($this->finishAction)(['location' => $location->id]) }}
        </li>
    @endforeach
</ul>
