@extends('print.layout', [
    'paper' => 'letter',
    'width' => 8.5,
    'height' => 11,
    'back' => \App\Filament\Resources\Households\HouseholdResource::getUrl(),
])

@section('styles')
        .sheet { padding: .5in; }
        .top { display: flex; justify-content: space-between; gap: .3in; margin-bottom: .3in; }
        .number { font-size: 72pt; font-weight: bold; line-height: 1; }
        .guardian { font-size: 24pt; font-weight: bold; margin-top: .15in; overflow-wrap: anywhere; }
        .pickup { font-size: 16pt; margin-top: .05in; }
        .barcode { width: 1.9in; }
        .child { border-top: 2px solid #000; padding: .5em 0; }
        .child-number { font-size: 1.3em; font-weight: bold; }
        .person { margin-left: .6em; }
        .answers { display: flex; flex-wrap: wrap; gap: 0 1.5em; margin: .2em 0 0; }
        .answers div { display: flex; gap: .4em; }
        .answers dt::after { content: ':'; }
        .answers dd { margin: 0; font-weight: bold; }
        /* Sizes and wishes share a line in a large household, so the text can stay bigger. */
        .many .answers { display: inline-flex; margin-right: 1.2em; }
        .many .person { margin-right: 1.2em; }
        .many .child { padding: .3em 0; }
        .sheet .content { height: auto; flex: 1; min-height: 0; }
        .sheet { display: flex; flex-direction: column; }
@endsection

@section('sheets')
    <main>
        @foreach ($sheets as $bag)
            <section class="sheet">
                <header class="top">
                    <div>
                        <div class="number">{{ $bag['number'] }}</div>
                        <div class="guardian">{{ $bag['guardian'] }}</div>
                        <div class="pickup">Pickup: {{ $bag['pickup'] }}</div>
                        <div class="pickup">{{ count($bag['children']) }} {{ Str::plural('child', count($bag['children'])) }}</div>
                    </div>
                    <div class="barcode">{!! $bag['barcode'] !!}{{ $bag['code'] }}</div>
                </header>
                <div @class(['content', 'many' => count($bag['children']) > 6]) data-number="{{ $bag['number'] }}" data-size="20">
                    @foreach ($bag['children'] as $child)
                        <article class="child">
                            <span class="child-number">{{ $child['number'] }}</span>
                            <span class="person">{{ $child['person'] }}</span>
                            <dl class="answers">
                                <div><dt>Shirt</dt><dd>{{ $child['shirt'] }}</dd></div>
                                <div><dt>Pants</dt><dd>{{ $child['pants'] }}</dd></div>
                                <div><dt>Shoes</dt><dd>{{ $child['shoes'] }}</dd></div>
                            </dl>
                            <dl class="answers">
                                @foreach ($child['wishes'] as $wish)
                                    <div><dt>Wish {{ $loop->iteration }}</dt><dd>{{ $wish }}</dd></div>
                                @endforeach
                            </dl>
                        </article>
                    @endforeach
                </div>
            </section>
        @endforeach
    </main>
@endsection
