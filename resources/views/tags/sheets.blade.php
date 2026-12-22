<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        @page { size: letter portrait; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; background: #e5e7eb; }

        .toolbar { padding: 1rem; background: #fff; line-height: 1.6; }
        .toolbar button { font: inherit; padding: .5rem 1rem; }
        .toolbar p { margin: .5rem 0 0; }
        .warning { color: #b91c1c; font-weight: bold; }

        /* The measurements come from the "Paper measurements" button on the Tags page. */
        .sheet { position: relative; width: {{ $layout::PAGE_WIDTH }}in; height: {{ $layout::PAGE_HEIGHT }}in; margin: 1rem auto; overflow: hidden; background: #fff; }
        .tag { position: absolute; left: {{ $layout->left }}in; width: {{ $layout->width }}in; height: {{ $layout->height }}in; padding: .3in .4in; }
        .outlined .tag { border: 1px dashed #000; }

        /* Sizes are in em, so the script below can shrink a tag with a lot of text to fit. */
        .content { display: flex; gap: .3in; height: 100%; overflow: hidden; font-size: 16pt; line-height: 1.2; }
        .details { flex: 1; min-width: 0; overflow-wrap: anywhere; }
        .number { font-size: 1.7em; font-weight: bold; }
        .person { font-size: 1.3em; margin-top: .1em; }
        .sizes { display: flex; gap: 1.2em; margin: .6em 0 0; }
        .sizes dt { font-size: .7em; }
        .sizes dd { margin: 0; font-weight: bold; }
        .wish-label { font-size: .7em; margin-top: .8em; }
        .wish { font-size: 1.4em; font-weight: bold; }
        .barcode { flex: none; width: 1.3in; text-align: center; font: 10pt monospace; }
        .barcode svg { display: block; width: 100%; }

        @media print {
            body { background: none; }
            .toolbar { display: none; }
            .sheet { margin: 0; break-after: page; }
            .sheet:last-child { break-after: auto; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print</button>
        <a href="{{ \App\Filament\Resources\Tags\TagResource::getUrl() }}">Back to tags</a>
        <p>
            <strong>{{ $title }}</strong>, {{ count($sheets) }} {{ Str::plural('sheet', count($sheets)) }}.
            In the print window, choose letter paper, 100% scale and no margins, and turn off headers and footers.
        </p>
        @if ($isTest)
            <p>Print this on plain paper and hold it against the perforated paper. If the dashed lines are off, change the paper measurements on the Tags page.</p>
        @endif
        <p class="warning" id="too-long" hidden>Some text does not fit. Shorten it before printing these tags: <span></span></p>
    </div>
    <main @class(['outlined' => $isTest])>
        @foreach ($sheets as $sheet)
            <section class="sheet">
                @foreach ($sheet as $index => $tag)
                    <article class="tag" style="top: {{ $layout->topOf($index) }}in">
                        <div class="content" data-number="{{ $tag['number'] }}">
                            <div class="details">
                                <div class="number">{{ $tag['number'] }}</div>
                                <div class="person">{{ ucfirst(collect([$tag['gender'], $tag['age']])->filter()->join(', ')) }}</div>
                                <dl class="sizes">
                                    <div><dt>Shirt</dt><dd>{{ $tag['shirt'] }}</dd></div>
                                    <div><dt>Pants</dt><dd>{{ $tag['pants'] }}</dd></div>
                                    <div><dt>Shoes</dt><dd>{{ $tag['shoes'] }}</dd></div>
                                </dl>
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
    <script>
        const tooLong = [];

        for (const content of document.querySelectorAll('.content')) {
            let size = 16;

            while (content.scrollHeight > content.clientHeight && size > 7) {
                size -= 0.5;
                content.style.fontSize = `${size}pt`;
            }

            if (content.scrollHeight > content.clientHeight) {
                tooLong.push(content.dataset.number);
            }
        }

        if (tooLong.length) {
            const warning = document.getElementById('too-long');
            warning.querySelector('span').textContent = tooLong.join(', ');
            warning.hidden = false;
        }
    </script>
</body>
</html>
