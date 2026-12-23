{{-- The button on the CheckIn page that calls the next household up. In the camera window too, see check-in/result. --}}
<div x-data="{ busy: false }">
    <template x-if="$wire.next">
        <div class="check-in-next">
            <div>
                <p>Next to call</p>
                <p class="check-in-household" x-text="`${$wire.next.number}, ${$wire.next.name}`"></p>
                <p x-text="`Appointment: ${$wire.next.appointment}${$wire.next.isLate ? ', arrived late' : ''}${$wire.next.isBagReady ? '' : ', bag not ready'}`"></p>
            </div>
            <x-filament::button
                size="xl"
                icon="heroicon-o-megaphone"
                x-bind:disabled="busy"
                x-on:click="busy = true; $wire.callNext($wire.next.id).finally(() => busy = false)"
            >Call next</x-filament::button>
        </div>
    </template>
    <template x-if="! $wire.next">
        <p class="check-in-next">Nobody is waiting to be called.</p>
    </template>
</div>
