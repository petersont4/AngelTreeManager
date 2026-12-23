<div class="scan-to-find">
    <style>
        .scan-to-find { display: none; }

        /* Phones and tablets: devices that are mainly used by touch. */
        @media (pointer: coarse) {
            .scan-to-find { display: block; }

            /* Below the bar, so a message such as "Nothing was found" does not cover this button. */
            .fi-no { top: 4rem; }
        }

        .fi-topbar .scan-to-find .fi-icon-btn,
        .fi-topbar .scan-to-find .fi-icon-btn:hover { color: #fff; }
    </style>
    <x-scanner
        icon-only
        kind="code"
        label="Scan a tag or appointment card"
        instructions="Hold the code on a gift tag, bag tag or appointment card up to the camera."
        failed="No code could be read. Try again closer up, or type it in the search bar."
        x-on:scanned="$wire.goToCode($event.detail)"
    />
</div>
