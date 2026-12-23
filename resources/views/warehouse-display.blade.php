{{-- Whose bags are needed on pickup day. Needs the data from WarehouseDisplayController. --}}
<x-display title="Warehouse display" heading="Warehouse" :$families :empty="['ready' => null, 'upNext' => [], 'checkedIn' => []]" :$time :$colors>
    <x-slot:styles>
        main { display: grid; grid-template-columns: 3fr 1fr; }
        main > div { min-width: 0; min-height: 0; display: flex; flex-direction: column; padding: 2vh 3vh; }
        main > div + div { padding: 2vh; background: #f3f4f6; border-left: .5vh solid #d1d5db; }
        h2 { margin: 0; font-size: 5vh; line-height: 1.2; }

        /* As big as five digits can be in this column. Longer numbers are made smaller by the script. */
        #ready { height: 42vh; overflow: hidden; font-weight: bold; line-height: 42vh; white-space: nowrap; font-variant-numeric: tabular-nums; color: {{ $colors[600] }}; }
        #ready + h2 { margin-top: 1vh; padding-top: 1vh; border-top: .5vh solid #d1d5db; }

        #ready.empty { font-weight: normal; font-size: 4vh !important; color: #4b5563; }
    </x-slot>

    <div>
        <h2>Family ready</h2>
        <div id="ready" aria-live="polite"></div>
        <h2>Up next</h2>
        <ul id="up-next"></ul>
        <p class="more" hidden></p>
    </div>
    <div>
        <h2>Checked in</h2>
        <ul id="checked-in"></ul>
        <p class="more" hidden></p>
    </div>

    <x-slot:script>
        const ready = document.getElementById('ready');

        function show() {
            ready.textContent = current.families.ready ?? 'None';
            ready.classList.toggle('empty', current.families.ready === null);
            shrink(ready, 42, 10);

            // The sizes are percentages of the screen's height, from the biggest to the smallest that can still be read.
            showList(document.getElementById('up-next'), current.families.upNext, 18, 8);
            showList(document.getElementById('checked-in'), current.families.checkedIn.map((number) => ({ number })), 9, 3.5);
        }
    </x-slot>
</x-display>
