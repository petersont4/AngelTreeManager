{{--
    What came of the last scan on the CheckIn page. Alpine fills it in, because
    Livewire does not update what is inside the camera window.
--}}
<div role="status">
    <template x-if="$wire.result">
        <div class="check-in-result" x-bind:style="`border-color: var(--${$wire.result.color}-500)`">
            <p style="font-weight: 600" x-text="$wire.result.title"></p>
            <template x-if="$wire.result.family">
                <div style="margin: .25rem 0">
                    <p class="check-in-family" x-text="`${$wire.result.family.number}, ${$wire.result.family.name}`"></p>
                    <p x-text="`Appointment: ${$wire.result.family.appointment}`"></p>
                </div>
            </template>
            <p x-text="$wire.result.body"></p>
            <template x-if="$wire.result.family && ! $wire.result.family.isBagReady">
                <p class="check-in-notice">This family's bag isn't marked ready yet.</p>
            </template>
            <template x-if="$wire.result.canCheckInAnyway">
                <div style="margin-top: .75rem">
                    <x-filament::button x-on:click="$wire.checkInFamily($wire.result.family.id, true)">Check in anyway</x-filament::button>
                </div>
            </template>
        </div>
    </template>
</div>
