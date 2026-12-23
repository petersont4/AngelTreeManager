{{-- Part of the ShowPickupDetails page. --}}
<div style="display: grid; gap: 1rem">
    <x-scanner
        kind="code"
        label="Scan the appointment card"
        help="Links this card to the family, so it can be scanned on pickup day."
        instructions="Hold the card's barcode up to the camera."
        failed="No barcode could be read. Try again closer up, or type the code under the barcode."
        :start-now="$scanNow"
        x-on:scanned="$wire.addPaperForm($event.detail)"
    />
    <form wire:submit="addPaperForm($wire.typedCode)" style="display: flex; flex-wrap: wrap; align-items: end; gap: .75rem">
        <label style="flex: 1 1 14rem; max-width: 22rem">
            <span class="fi-fo-field-label-content">Or type the code under the barcode</span>
            <x-filament::input.wrapper style="margin-top: .5rem">
                <x-filament::input type="text" wire:model="typedCode" placeholder="APMT-XXXX-XXXX" autocomplete="off" required />
            </x-filament::input.wrapper>
        </label>
        <x-filament::button type="submit" color="gray">Add</x-filament::button>
    </form>
</div>
