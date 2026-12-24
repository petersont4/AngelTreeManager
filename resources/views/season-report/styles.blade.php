{{-- The charts are plain HTML, so they stay sharp on paper. Their colors were checked for color blindness. --}}
<style>
    .fi-page { --report-blue: #257de0; --report-orange: #f47230; --report-aqua: #00b894; --report-gray: #d4d4d8; }
    .dark .fi-page { --report-blue: #338ced; --report-orange: #e76624; --report-aqua: #00a888; --report-gray: #52525b; }
    .report-blue { background-color: var(--report-blue); }
    .report-orange { background-color: var(--report-orange); }
    .report-aqua { background-color: var(--report-aqua); }
    .report-gray { background-color: var(--report-gray); }

    .report-year { display: flex; align-items: center; gap: .75rem; font-weight: 600; }

    .report-numbers { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9.5rem), 1fr)); }
    .report-numbers > div { padding: 1rem 1.25rem; border: 1px solid var(--gray-200); border-radius: .75rem; background-color: #fff; }
    .report-numbers dt, .report-numbers dd + dd, .report-note { font-size: .875rem; line-height: 1.25rem; color: var(--gray-600); }
    .report-numbers dt + dd { margin: .25rem 0; font-size: 2.25rem; line-height: 2.5rem; font-weight: 600; }

    .report-legend { display: flex; flex-wrap: wrap; gap: .25rem 1.25rem; margin-bottom: 1rem; font-size: .875rem; }
    .report-legend li { display: flex; align-items: center; gap: .5rem; }
    .report-legend span { width: .75rem; height: .75rem; border-radius: .1875rem; }

    .report-bars { display: grid; grid-template-columns: fit-content(14rem) minmax(0, 1fr); align-items: center; gap: .625rem 1rem; font-size: .875rem; }
    .report-bar { display: flex; align-items: center; gap: .5rem; padding-inline-end: 3.5rem; }
    .report-bar > div { flex: none; display: flex; gap: 2px; height: 1.5rem; }
    .report-bar > div > span { flex: 1 1 0; min-width: 2px; padding-inline: .375rem; overflow: visible; font-weight: 600; line-height: 1.5rem; color: #0b0b0b; }
    .report-bar > div > .report-blue { color: #fff; }
    .report-bar > div > span:last-child { border-radius: 0 .25rem .25rem 0; }
    .report-bar > strong { margin-inline-end: -3.5rem; font-weight: 600; }
    .report-bar span:focus-visible { outline: 2px solid var(--gray-600); outline-offset: 2px; }

    .report-table { margin-top: 1.5rem; overflow-x: auto; }
    .report-table table { width: 100%; font-size: .875rem; font-variant-numeric: tabular-nums; }
    .report-table :is(th, td) { padding: .5rem .75rem; text-align: end; vertical-align: bottom; border-bottom: 1px solid var(--gray-200); }
    .report-table tbody th { font-weight: 400; }
    .report-table th:first-child { padding-inline-start: 0; text-align: start; }
    .report-table :is(thead, tfoot) :is(th, td) { font-weight: 600; }
    .report-table .report-unknown { text-align: center; font-weight: 400; color: var(--gray-600); }
    .report-table .report-so-far { white-space: nowrap; }
    .report-note { margin-top: .75rem; }

    .dark .report-numbers > div { border-color: var(--gray-700); background-color: var(--gray-900); }
    .dark :is(.report-numbers dt, .report-numbers dd + dd, .report-note, .report-table .report-unknown) { color: var(--gray-400); }
    .dark .report-table :is(th, td) { border-color: var(--gray-700); }
    .dark .report-bar .report-gray { color: #fff; }

    @media (max-width: 40rem) {
        .report-numbers { grid-template-columns: 1fr 1fr; }
        .report-numbers > div:last-child:nth-child(odd) { grid-column: 1 / -1; }
        .report-bars { grid-template-columns: minmax(0, 1fr); gap: .25rem; }
        .report-bar + span { margin-top: .5rem; }
    }

    /* Only the report goes on paper: no menu, buttons or choice of year. The year is in the heading. */
    @media print {
        @page { margin: .5in; }
        .fi-topbar-ctn, .fi-topbar, .fi-sidebar, .fi-sidebar-close-overlay, .fi-header-actions-ctn, .report-year, footer { display: none !important; }
        .fi-main { max-width: none !important; padding: 0 !important; }
        .fi-page-header-main-ctn { padding-block: 0 !important; gap: 1rem !important; }
        .fi-page-content { gap: 1rem !important; }
        .report-numbers { grid-template-columns: repeat(5, 1fr); gap: .5rem; }
        .report-numbers > div { grid-column: auto !important; padding: .75rem; }
        .report-numbers dt + dd { font-size: 1.75rem; }
        .report-bars { grid-template-columns: fit-content(14rem) minmax(0, 1fr); gap: .5rem 1rem; }
        .report-bar + span { margin-top: 0; }
        .report-table { overflow: visible; }
        .report-table :is(th, td) { padding-block: .25rem; }
        .fi-section, .report-numbers > div { box-shadow: none !important; }
        /* A chart and its table stay together on one page when they fit. */
        .fi-section, .report-numbers, .report-bar, .report-table tr { break-inside: avoid; }
        .fi-section-header, .report-legend { break-after: avoid; }
        /* Browsers leave out background colors unless they are asked for, and the bars are made of them. */
        .report-bar span, .report-legend span { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
    }
</style>
<script>
    // Paper is white, so dark mode is off while printing.
    if (! window.reportPrintsInLightMode) {
        window.reportPrintsInLightMode = true;
        let wasDark = false;

        window.addEventListener('beforeprint', () => {
            wasDark = document.querySelector('.report-numbers') !== null && document.documentElement.classList.contains('dark');
            if (wasDark) document.documentElement.classList.remove('dark');
        });
        window.addEventListener('afterprint', () => {
            if (wasDark) document.documentElement.classList.add('dark');
        });
    }
</script>
