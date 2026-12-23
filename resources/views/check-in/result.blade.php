{{--
    What came of the last scan on the CheckIn page. Alpine fills it in, because
    Livewire does not update what is inside the camera window.
--}}
<div role="status">
    <template x-if="$wire.result">
        <div class="check-in-result" x-bind:style="`border-color: var(--${$wire.result.color}-500)`">
            <p style="font-weight: 600" x-text="$wire.result.title"></p>
            <template x-if="$wire.result.household">
                <div style="margin: .25rem 0">
                    <p class="check-in-household" x-text="`${$wire.result.household.number}, ${$wire.result.household.name}`"></p>
                    <p x-text="`Appointment: ${$wire.result.household.appointment}`"></p>
                </div>
            </template>
            <p x-text="$wire.result.body"></p>
            <template x-if="$wire.result.household && ! $wire.result.household.isBagReady">
                <p class="check-in-notice">This household's bag isn't marked ready yet.</p>
            </template>
            <template x-if="$wire.result.canCheckInAnyway">
                <div style="margin-top: .75rem">
                    <x-filament::button x-on:click="$wire.checkInHousehold($wire.result.household.id, true)">Check in anyway</x-filament::button>
                </div>
            </template>
        </div>
    </template>
</div>
