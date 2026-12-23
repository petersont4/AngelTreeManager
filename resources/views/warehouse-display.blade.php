{{-- Whose bags are needed on pickup day. Needs the data from WarehouseDisplayController. --}}
<x-display title="Warehouse display" heading="Warehouse" :$data :empty="['ready' => null, 'upNext' => [], 'checkedIn' => []]" :$colors>
    <x-slot:styles>
        main { display: grid; grid-template-columns: 3fr 1fr; }
        main > div { min-width: 0; min-height: 0; display: flex; flex-direction: column; padding: 2vh 3vh; }
        main > div + div { padding: 2vh 2vh 0; background: #f3f4f6; border-left: .5vh solid #d1d5db; }
        h2 { margin: 0; font-size: 5vh; line-height: 1.2; }

        /* As big as five digits can be in this column. Longer numbers are made smaller by the script. */
        #ready { height: 34vh; overflow: hidden; font-weight: bold; line-height: 34vh; white-space: nowrap; font-variant-numeric: tabular-nums; color: {{ $colors[600] }}; }
        #ready-items { height: 8vh; overflow: hidden; font-weight: bold; line-height: 8vh; white-space: nowrap; }
        #ready-items + h2 { margin-top: 1vh; padding-top: 1vh; border-top: .5vh solid #d1d5db; }

        /* What to bring, under the number and never wider than it. It stays big enough to read when the numbers shrink. */
        li small { display: block; width: 0; min-width: 100%; margin-top: .1em; font-size: max(.3em, 2.4vh); line-height: 1.1; }

        /* One number per row, the next to be called up on top. Those that don't fit run off the bottom of the screen. */
        #checked-in { flex-direction: column; flex-wrap: nowrap; font-size: min(9vh, 5vw); }

        #ready.empty { font-weight: normal; font-size: 4vh !important; color: #4b5563; }
    </x-slot>

    <div>
        <h2>Household ready</h2>
        <div id="ready" aria-live="polite"></div>
        <div id="ready-items" aria-live="polite"></div>
        <h2>Up next</h2>
        <ul id="up-next"></ul>
        <p class="more" hidden></p>
    </div>
    <div>
        <h2>Checked in</h2>
        <ul id="checked-in"></ul>
    </div>

    <x-slot:script>
        const ready = document.getElementById('ready');
        const readyItems = document.getElementById('ready-items');

        function show() {
            ready.textContent = current.households.ready?.number ?? 'None';
            ready.classList.toggle('empty', current.households.ready === null);
            shrink(ready, 34, 10);

            readyItems.textContent = current.households.ready?.items ?? '';
            shrink(readyItems, 7, 3);

            // The sizes are percentages of the screen's height, from the biggest to the smallest that can still be read.
            showList(document.getElementById('up-next'), current.households.upNext, 18, 8);

            fillList(document.getElementById('checked-in'), current.households.checkedIn);
        }
    </x-slot>
</x-display>
