<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Blank paper forms</title>
    <style>
        @page { size: letter; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, sans-serif; color: #000; background: #fff; }
        .toolbar { padding: 1rem; background: #f3f4f6; }
        .toolbar button { font: inherit; padding: .5rem 1rem; }
        .sheet { width: 8.5in; max-width: 100%; margin: 0 auto; }
        .slip { height: 5.5in; padding: .6in .75in; }
        .slip + .slip { border-top: 1px dashed #999; }
        h1 { margin: 0 0 .5in; font-size: 20pt; }
        .line { display: flex; align-items: flex-end; gap: .15in; margin-bottom: .5in; font-size: 14pt; }
        .line span { flex: 1; border-bottom: 1px solid #000; }
        p { margin: 0; font-size: 12pt; }
        @media print { .toolbar { display: none; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print</button>
        Two forms per sheet. Choose the number of copies when printing, then cut along the dashed line.
    </div>
    <main class="sheet">
        @foreach (range(1, 2) as $slip)
            <section class="slip">
                <h1>{{ config('app.name') }}</h1>
                <div class="line">Family number <span></span></div>
                <div class="line">Name <span></span></div>
                <div class="line">Pickup date <span></span> Time <span></span></div>
                <p>Please keep this form and bring it with you when you pick up your gifts.</p>
            </section>
        @endforeach
    </main>
</body>
</html>
