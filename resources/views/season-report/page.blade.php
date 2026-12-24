{{-- The App\Filament\Pages\SeasonReport page. --}}
@use('App\Filament\Pages\SeasonReport')
@use('Illuminate\Support\Number')
<x-filament-panels::page>
    @include('season-report.styles')

    @if ($tags === null)
        <x-filament::empty-state icon="heroicon-o-calendar-days" heading="No program year is set up yet">
            <x-slot name="description">The report shows up here once there is one.</x-slot>
        </x-filament::empty-state>
    @else
        @if ($this->years->count() > 1)
            <label class="report-year">
                <span>Year</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="year">
                        @foreach ($this->years as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
        @endif

        <dl class="report-numbers">
            <div>
                <dt>Households served</dt>
                <dd>{{ Number::format($households['served']) }}</dd>
                <dd>of {{ Number::format($households['registered']) }} registered</dd>
            </div>
            <div>
                <dt>Children served</dt>
                <dd>{{ Number::format($children['served']) }}</dd>
                <dd>of {{ Number::format($children['registered']) }} registered</dd>
            </div>
            <div>
                <dt>Tags returned</dt>
                <dd>{{ Number::format($tags->returned) }}</dd>
                <dd>{{ SeasonReport::percent($tags->returned, $tags->sent()) }} of {{ Number::format($tags->sent()) }} printed</dd>
            </div>
            <div>
                <dt>Tags unreturned</dt>
                <dd>{{ Number::format($tags->unreturned()) }}</dd>
                <dd>{{ Number::format($substituted) }} of them substituted</dd>
            </div>
            <div>
                <dt>Number of donors</dt>
                <dd>{{ Number::format($donors) }}</dd>
                <dd>one for each gift returned, Forgotten Angel tags included</dd>
            </div>
        </dl>

        <x-filament::section heading="Households and children" description="A household is served once its bag is picked up.">
            @include('season-report.legend', ['parts' => SeasonReport::servedParts($households)])
            <div class="report-bars">
                <span>Households</span>
                @include('season-report.bar', ['parts' => SeasonReport::servedParts($households), 'longest' => $households['registered']])
                <span>Children</span>
                @include('season-report.bar', ['parts' => SeasonReport::servedParts($children), 'longest' => $children['registered']])
            </div>
        </x-filament::section>

        <x-filament::section heading="Tags returned" description="Each wish counts once, however often its tag was printed. A gift that was substituted still counts as unreturned.">
            @include('season-report.legend', ['parts' => SeasonReport::tagParts($tags)])
            <div class="report-bars">
                <span>All tags</span>
                @include('season-report.bar', ['parts' => SeasonReport::tagParts($tags), 'longest' => $tags->sent()])
            </div>
        </x-filament::section>

        <x-filament::section heading="Tags at each location" description="A tag that was printed again or moved counts at every location it was sent to, so these can add up to more than the tags above.">
            @include('season-report.locations', ['locations' => $locations])
        </x-filament::section>

        @if ($forgottenAngels->isNotEmpty())
            <x-filament::section heading="Forgotten Angel tags" description="Tags for spare gifts. Of the numbers above, they count only in the number of donors.">
                @include('season-report.locations', ['locations' => $forgottenAngels])
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
