{{-- A chart with a bar for each location, and the same numbers in a table. Needs $locations: TagResults by name. --}}
@use('App\Filament\Pages\SeasonReport')
@use('Illuminate\Support\Number')
@php($total = App\Support\TagResults::sum($locations))
@if ($locations->isEmpty())
    <p>No tags were sent to a location yet.</p>
@else
    @include('season-report.legend', ['parts' => SeasonReport::tagParts($total)])
    <div class="report-bars">
        @foreach ($locations as $name => $counts)
            <span>{{ $name }}</span>
            @include('season-report.bar', ['parts' => SeasonReport::tagParts($counts), 'longest' => $locations->max(fn ($counts) => $counts->sent())])
        @endforeach
    </div>

    <div class="report-table">
        <table>
            <thead>
                <tr>
                    <th scope="col">Location</th>
                    <th scope="col">Sent</th>
                    <th scope="col">Returned</th>
                    <th scope="col">Taken</th>
                    <th scope="col">Taken, never returned</th>
                    <th scope="col">Not taken</th>
                </tr>
            </thead>
            @foreach ([[$locations, 'tbody'], [collect(['All locations' => $total]), 'tfoot']] as [$rows, $element])
                <{{ $element }}>
                    @foreach ($rows as $name => $counts)
                        <tr>
                            <th scope="row">{{ $name }}</th>
                            <td>{{ Number::format($counts->sent()) }}</td>
                            <td>{{ Number::format($counts->returned) }}</td>
                            @if ($counts->taken() === null)
                                <td colspan="2" class="report-unknown">Not known yet</td>
                                <td class="report-so-far">{{ $counts->notTaken > 0 ? Number::format($counts->notTaken).' so far' : '–' }}</td>
                            @else
                                <td>{{ Number::format($counts->taken()) }}</td>
                                <td>{{ Number::format($counts->neverReturned) }}</td>
                                <td>{{ Number::format($counts->notTaken) }}</td>
                            @endif
                        </tr>
                    @endforeach
                </{{ $element }}>
            @endforeach
        </table>
    </div>

    @if ($total->unknown > 0)
        <p class="report-note">
            "Not known yet": a tag that someone took looks the same as one that is still hanging there. To see how many
            were taken, scan the leftover tags on the "Leftover tags" page, then mark the location as finished at the bottom of that page.
        </p>
    @endif
@endif
