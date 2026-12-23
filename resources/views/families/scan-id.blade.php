{{-- The photo is read by public/js/scan-id.js in the browser. It has no name and no wire:model, so it is never sent to the server. --}}
<div
    x-data="{
        busy: false,
        message: '',
        async scan(event) {
            const photo = event.target.files[0]
            event.target.value = ''
            if (! photo) return

            this.busy = true
            this.message = ''
            try {
                const { readId } = await import(@js(asset('js/scan-id.js').'?v='.filemtime(public_path('js/scan-id.js'))))
                const details = await readId(photo)

                if (details) {
                    if (details.firstName) $wire.set('data.guardian_first_name', details.firstName, false)
                    if (details.lastName) $wire.set('data.guardian_last_name', details.lastName, false)
                    if (details.address) $wire.set('data.address', details.address, false)
                    this.message = 'Name and address filled in. Check them against the card, since people move.'
                } else {
                    this.message = 'No barcode could be read. Fill the photo with the wide barcode on the back, in good light, and hold steady. Or type the details in.'
                }
            } catch (error) {
                console.error(error)
                this.message = 'Scanning did not work on this device. Type the details in instead.'
            }
            this.busy = false
        },
    }"
>
    <input type="file" accept="image/*" capture="environment" x-ref="photo" x-on:change="scan" hidden aria-label="Photo of the back of the ID">
    <x-filament::button color="gray" icon="heroicon-o-camera" x-on:click="$refs.photo.click()" x-bind:disabled="busy">
        <span x-text="busy ? 'Reading…' : 'Scan the guardian\'s ID'">Scan the guardian's ID</span>
    </x-filament::button>
    <p class="fi-sc-text" style="margin-top: .5rem" role="status" x-text="message || 'Take a photo of the barcode on the back of a driver\'s license or state ID. The photo is not kept.'"></p>
</div>
