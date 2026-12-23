@extends('print.layout', [
    'paper' => 'legal',
    'width' => $layout::PAGE_WIDTH,
    'height' => $layout::PAGE_HEIGHT,
    'back' => $back,
])

@section('styles')
        /* The measurements come from the "Paper measurements" button on the Tags page. */
        .tag { position: absolute; top: {{ $layout->top }}in; width: {{ $layout->width }}in; height: {{ $layout->height }}in; padding: .5in .25in; }
        .outlined .tag { border: 1px dashed #000; }

        .content { display: flex; flex-direction: column; gap: .3in; }
        .number { font-size: 1.15em; font-weight: bold; white-space: nowrap; }
        .heading { font-size: 1.3em; font-weight: bold; margin-bottom: .5em; }
        .person { margin-top: .2em; }
        .sizes { margin: 1em 0 0; }
        .sizes dt, .wish-label { font-size: .6em; }
        .sizes dd { margin: 0 0 .4em; font-weight: bold; }
        .wish-label { margin-top: 1.5em; }
        .wish { font-size: 1.2em; font-weight: bold; }
        .barcode { width: 1.6in; margin: auto auto 0; }
@endsection

@section('help')
    @if ($isTest)
        <p>Print this on plain paper and hold it against the perforated paper. If the dashed lines are off, change the paper measurements on the Tags page.</p>
    @endif
@endsection

@section('sheets')
    <main @class(['outlined' => $isTest])>
        @foreach ($sheets as $sheet)
            <section class="sheet">
                @foreach ($sheet as $index => $tag)
                    <article class="tag" style="left: {{ $layout->leftOf($index) }}in">
                        <div class="content" data-number="{{ $tag['number'] ?? $tag['wish'] }}">
                            <div class="details">
                                {{-- A Forgotten Angel tag is for no particular child, so it has no number or sizes. --}}
                                @isset($tag['heading'])
                                    <div class="heading">{{ $tag['heading'] }}</div>
                                    <div class="person">{{ $tag['person'] }}</div>
                                @else
                                    <div class="number">{{ $tag['number'] }}</div>
                                    <div class="person">{{ $tag['person'] }}</div>
                                    <dl class="sizes">
                                        <div><dt>Shirt</dt><dd>{{ $tag['shirt'] }}</dd></div>
                                        <div><dt>Pants</dt><dd>{{ $tag['pants'] }}</dd></div>
                                        <div><dt>Shoes</dt><dd>{{ $tag['shoes'] }}</dd></div>
                                    </dl>
                                @endisset
                                <div class="wish-label">Wish</div>
                                <div class="wish">{{ $tag['wish'] }}</div>
                            </div>
                            <div class="barcode">{!! $tag['barcode'] !!}{{ $tag['code'] }}</div>
                        </div>
                    </article>
                @endforeach
            </section>
        @endforeach
    </main>
@endsection
