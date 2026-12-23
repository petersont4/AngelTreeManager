<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Blank appointment cards</title>
    <style>
        @page { size: letter; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, sans-serif; color: #000; background: #fff; }
        .toolbar { padding: 1rem; background: #f3f4f6; }
        .toolbar button { font: inherit; padding: .5rem 1rem; }
        .sheet { width: 8.5in; max-width: 100%; margin: 0 auto; }
        .slip { height: 5.5in; padding: .6in .75in; overflow: hidden; }
        .slip:nth-child(even) { border-top: 1px dashed #999; }
        header { display: flex; justify-content: space-between; align-items: flex-start; gap: .25in; height: 1.7in; margin-bottom: .1in; }
        h1 { margin: .1in 0 0; font-size: 20pt; }
        .barcode { flex: none; width: 1.5in; text-align: center; font: 9pt monospace; }
        .barcode svg { display: block; width: 100%; }
        .line { display: flex; align-items: flex-end; gap: .15in; margin-bottom: .42in; font-size: 14pt; }
        .line span { flex: 1; border-bottom: 1px solid #000; }
        p { margin: 0; font-size: 12pt; }
        @media print {
            .toolbar { display: none; }
            .sheet { break-after: page; }
            .sheet:last-child { break-after: auto; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print</button>
        {{ count($forms) }} cards, two per sheet. Print one copy only, because every barcode is different, then cut along the dashed line.
        For more cards, close this tab and choose Blank appointment cards again.
    </div>
    @foreach ($forms->chunk(2) as $sheet)
        <main class="sheet">
            @foreach ($sheet as $form)
                <section class="slip">
                    <header>
                        <h1>{{ config('app.name') }}</h1>
                        <div class="barcode">{!! App\Support\Barcode::svg($form->code) !!}{{ App\Support\Barcode::readable($form->code) }}</div>
                    </header>
                    <div class="line">Household number <span></span></div>
                    <div class="line">Name <span></span></div>
                    <div class="line">Pickup date <span></span> Time <span></span></div>
                    <p>Please keep this card and bring it with you when you pick up your gifts.</p>
                </section>
            @endforeach
        </main>
    @endforeach
</body>
</html>
