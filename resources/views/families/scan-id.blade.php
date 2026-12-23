{{--
    Pictures are read by public/js/scan-id.js in the browser. The file input has no name and no wire:model, so nothing
    is sent to the server. Phones and tablets open their own camera, which takes sharper pictures; computers use a webcam.
--}}
<div
    wire:ignore
    x-data="{
        busy: false,
        message: '',
        cameras: [],
        camera: '',
        stream: null,
        watching: null,

        load: () => import(@js(asset('js/scan-id.js').'?v='.filemtime(public_path('js/scan-id.js')))),

        start() {
            const isMobile = /Android|iPhone|iPad/.test(navigator.userAgent)
                || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1) // iPads say they are Macs.

            // Browsers only allow webcams on secure (https) pages.
            isMobile || ! navigator.mediaDevices ? this.$refs.photo.click() : this.openCamera()
        },

        async openCamera() {
            this.message = ''
            this.$refs.dialog.open || this.$refs.dialog.showModal()
            this.stopCamera()
            const watching = this.watching = new AbortController()

            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: {
                        width: { ideal: 1920 },
                        height: { ideal: 1080 },
                        ...(this.camera ? { deviceId: { exact: this.camera } } : {}),
                    },
                })

                // Closed while the browser was still asking for permission.
                if (watching.signal.aborted) {
                    stream.getTracks().forEach((track) => track.stop())
                    return
                }

                this.stream = stream
                this.cameras = (await navigator.mediaDevices.enumerateDevices()).filter((device) => device.kind === 'videoinput')
                this.camera = stream.getVideoTracks()[0].getSettings().deviceId ?? ''
                this.$refs.video.srcObject = stream
                await this.$refs.video.play()

                const { watchForId } = await this.load()
                const details = await watchForId(this.$refs.video, watching.signal)

                if (details) {
                    this.fillIn(details)
                    this.$refs.dialog.close()
                }
            } catch (error) {
                if (watching.signal.aborted) return

                console.error(error)
                this.$refs.dialog.close()
                this.message = error.name === 'NotAllowedError'
                    ? 'The browser is not allowed to use the camera. Allow it in the address bar and try again, or type the details in.'
                    : 'The camera could not be opened. Type the details in instead.'
            }
        },

        stopCamera() {
            this.watching?.abort()
            this.stream?.getTracks().forEach((track) => track.stop())
            this.stream = null
        },

        async readPhoto(event) {
            const photo = event.target.files[0]
            event.target.value = ''
            if (! photo) return

            this.$refs.dialog.close()
            this.busy = true
            this.message = ''
            try {
                const { readId } = await this.load()
                const details = await readId(photo)

                details
                    ? this.fillIn(details)
                    : this.message = 'No barcode could be read. Fill the photo with the wide barcode on the back, in good light, and hold steady. Or type the details in.'
            } catch (error) {
                console.error(error)
                this.message = 'Scanning did not work on this device. Type the details in instead.'
            }
            this.busy = false
        },

        fillIn(details) {
            if (details.firstName) $wire.set('data.guardian_first_name', details.firstName, false)
            if (details.lastName) $wire.set('data.guardian_last_name', details.lastName, false)
            if (details.address) {
                // All together, so nothing is left over from an address typed earlier.
                $wire.set('data.address', details.address, false)
                $wire.set('data.address_2', details.address2, false)
                $wire.set('data.city', details.city, false)
                $wire.set('data.state', details.state, false)
                $wire.set('data.zip', details.zip) // Without false, so the address is checked for duplicates.
            }
            this.message = 'Name and address filled in. Check them against the card, since people move.'
        },

        destroy() {
            this.stopCamera()
        },
    }"
>
    <input type="file" accept="image/*" capture="environment" x-ref="photo" x-on:change="readPhoto" hidden aria-label="Photo of the back of the ID">
    <x-filament::button color="gray" icon="heroicon-o-camera" x-on:click="start" x-bind:disabled="busy">
        <span x-text="busy ? 'Reading…' : 'Scan the guardian\'s ID'">Scan the guardian's ID</span>
    </x-filament::button>
    <p class="fi-sc-text" style="margin-top: .5rem" role="status" x-text="message || 'Uses the barcode on the back of a driver\'s license or state ID. No picture is kept.'"></p>

    <style>
        .scan-id-dialog { margin: auto; width: min(48rem, 95vw); padding: 1.25rem; border: 0; border-radius: .75rem; background: #fff; color: #18181b; }
        .scan-id-dialog select { max-width: 16rem; padding: .375rem .5rem; border: 1px solid #a1a1aa; border-radius: .5rem; background: inherit; }
        .dark .scan-id-dialog { background: #18181b; color: #fff; }
    </style>
    <dialog
        x-ref="dialog"
        x-on:close="stopCamera"
        aria-label="Scan the guardian's ID"
        class="scan-id-dialog"
    >
        <p style="margin-bottom: .75rem">Hold the back of the card up to the camera, so the wide barcode fills most of the picture. It is read as soon as it is sharp enough.</p>
        <video x-ref="video" muted playsinline style="width: 100%; aspect-ratio: 16 / 9; border-radius: .5rem; background: #000"></video>
        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; margin-top: .75rem">
            <label x-show="cameras.length > 1">
                Camera
                <select x-model="camera" x-on:change="openCamera">
                    <template x-for="device in cameras" x-bind:key="device.deviceId">
                        <option x-bind:value="device.deviceId" x-bind:selected="device.deviceId === camera" x-text="device.label || 'Camera'"></option>
                    </template>
                </select>
            </label>
            <x-filament::button color="gray" x-on:click="$refs.photo.click()">Use a photo instead</x-filament::button>
            <x-filament::button color="gray" x-on:click="$refs.dialog.close()">Cancel</x-filament::button>
        </div>
    </dialog>
</div>
