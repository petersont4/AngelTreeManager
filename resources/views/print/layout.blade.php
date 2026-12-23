{{-- A page for the printer. Needs $title, $paper (legal or letter), $width and $height in inches, and $sheets. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        @page { size: {{ $paper }} portrait; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; background: #e5e7eb; }

        .toolbar { padding: 1rem; background: #fff; line-height: 1.6; }
        .toolbar button { font: inherit; padding: .5rem 1rem; }
        .toolbar p { margin: .5rem 0 0; }
        .warning { color: #b91c1c; font-weight: bold; }

        .sheet { position: relative; width: {{ $width }}in; height: {{ $height }}in; margin: 1rem auto; overflow: hidden; background: #fff; }
        .barcode { flex: none; text-align: center; font: 11pt monospace; }
        .barcode svg { display: block; width: 100%; }

        /* Sizes inside are in em, so the script below can shrink a page with a lot of text to fit. */
        .content { height: 100%; overflow: hidden; font-size: 22pt; line-height: 1.2; }

        @yield('styles')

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
        <a href="{{ $back }}">Back</a>
        <p>
            <strong>{{ $title }}</strong>, {{ count($sheets) }} {{ Str::plural('sheet', count($sheets)) }}.
            In the print window, choose {{ $paper }} paper ({{ $width }} x {{ $height }}), 100% scale and no margins, and turn off headers and footers.
        </p>
        @yield('help')
        <p class="warning" id="too-long" hidden>Some text does not fit. Shorten it before printing these: <span></span></p>
    </div>
    @yield('sheets')
    <script>
        const tooLong = [];

        for (const content of document.querySelectorAll('.content')) {
            let size = parseFloat(content.dataset.size ?? 22);

            content.style.fontSize = `${size}pt`;

            // Keep long words whole if that does not make the text too small.
            while (content.scrollWidth > content.clientWidth && size > 14) {
                size -= 0.5;
                content.style.fontSize = `${size}pt`;
            }

            content.style.overflowWrap = 'anywhere';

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
