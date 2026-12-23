{{-- The numbers that have been called on pickup day. Needs the data from WaitingRoomDisplayController. --}}
<x-display title="Waiting room display" heading="Now calling" :$families :empty="[]" :$time :$colors>
    <x-slot:styles>
        main { display: flex; flex-direction: column; }
        .more { padding: 0 3vh 2vh; text-align: center; }
        ul#called { margin: 0; padding: 3vh; align-content: safe center; justify-content: safe center; }
        ul#called.empty { font-size: 7vh !important; }

        /* A number that was just called slowly fades between two shades, to catch the eye of its family. */
        li.new { animation: just-called 2s ease-in-out infinite; }
        @keyframes just-called { 50% { background: {{ $colors[400] }}; border-color: {{ $colors[400] }}; } }
    </x-slot>

    <ul id="called" aria-live="polite"></ul>
    <p class="more" hidden></p>

    <x-slot:script>
        const called = document.getElementById('called');

        function show() {
            // The sizes are percentages of the screen's height. Numbers get smaller as more are called.
            showList(called, current.families, 50, 10, 'Please wait for your number to be called.');

            // The list is made again on every check, so pick up the fading where it was.
            called.querySelectorAll('.new').forEach((item) => item.style.animationDelay = `-${Date.now() % 2000}ms`);
        }
    </x-slot>
</x-display>
