{{-- Part of the UpNext page. --}}
<div style="display: grid; gap: 1rem">
    <x-scanner
        kind="code"
        label="Scan the appointment card"
        help="Calls the family up and sends its bag number to the warehouse."
        instructions="Hold the card's barcode up to the camera."
        failed="No barcode could be read. Try again closer up, or type the code under the barcode."
        x-on:scanned="$wire.callUpByCode($event.detail)"
    />
    <form wire:submit="callUpByCode($wire.typedCode)" style="display: flex; flex-wrap: wrap; align-items: end; gap: .75rem">
        <label style="flex: 1 1 14rem; max-width: 22rem">
            <span class="fi-fo-field-label-content">Or type the code under the barcode</span>
            <x-filament::input.wrapper style="margin-top: .5rem">
                <x-filament::input type="text" wire:model="typedCode" placeholder="APMT-XXXX-XXXX" autocomplete="off" required />
            </x-filament::input.wrapper>
        </label>
        <x-filament::button type="submit" color="gray">Call up</x-filament::button>
    </form>
</div>
