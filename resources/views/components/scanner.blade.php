{{--
    A button that scans a barcode with the camera, then fires a "scanned" event with the result.

    kind: "id" or "code", see public/js/scanner.js, which reads the picture in the browser. The file input has no name
    and no wire:model, so nothing is sent to the server.
    photo-on-phones: open the phone's own camera to take a picture, which is sharper than video.
--}}
@props(['kind', 'label', 'help', 'instructions', 'failed', 'done' => '', 'photoOnPhones' => false])

<div
    {{ $attributes }}
    wire:ignore
    x-data="{
        busy: false,
        message: '',
        cameras: [],
        camera: '',
        stream: null,
        watching: null,

        load: () => import(@js(asset('js/scanner.js').'?v='.filemtime(public_path('js/scanner.js')))),

        start() {
            const isMobile = /Android|iPhone|iPad/.test(navigator.userAgent)
                || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1) // iPads say they are Macs.

            // Browsers only allow webcams on secure (https) pages.
            const canUseVideo = navigator.mediaDevices && ! (isMobile && @js($photoOnPhones))

            canUseVideo ? this.openCamera() : this.$refs.photo.click()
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
                        ...(this.camera ? { deviceId: { exact: this.camera } } : { facingMode: 'environment' }),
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

                const { watchCamera } = await this.load()
                const result = await watchCamera(@js($kind), this.$refs.video, watching.signal)

                if (result) {
                    this.$refs.dialog.close()
                    this.finish(result)
                }
            } catch (error) {
                if (watching.signal.aborted) return

                console.error(error)
                this.$refs.dialog.close()
                this.message = error.name === 'NotAllowedError'
                    ? 'The browser is not allowed to use the camera. Allow it in the address bar and try again, or type it in.'
                    : 'The camera could not be opened. Type it in instead.'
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
                const { readPhoto } = await this.load()
                const result = await readPhoto(@js($kind), photo)

                result ? this.finish(result) : this.message = @js($failed)
            } catch (error) {
                console.error(error)
                this.message = 'Scanning did not work on this device. Type it in instead.'
            }
            this.busy = false
        },

        finish(result) {
            this.message = @js($done); // The semicolon is needed: PHP swallows a line break right after its closing tag.
            this.$dispatch('scanned', result)
        },

        destroy() {
            this.stopCamera()
        },
    }"
>
    <input type="file" accept="image/*" capture="environment" x-ref="photo" x-on:change="readPhoto" hidden aria-label="Photo of the barcode">
    <x-filament::button color="gray" icon="heroicon-o-camera" x-on:click="start" x-bind:disabled="busy">
        <span x-text="busy ? 'Reading…' : @js($label)">{{ $label }}</span>
    </x-filament::button>
    <p class="fi-sc-text" style="margin-top: .5rem" role="status" x-text="message || @js($help)"></p>

    <style>
        .scanner-dialog { margin: auto; width: min(48rem, 95vw); padding: 1.25rem; border: 0; border-radius: .75rem; background: #fff; color: #18181b; }
        .scanner-dialog select { max-width: 16rem; padding: .375rem .5rem; border: 1px solid #a1a1aa; border-radius: .5rem; background: inherit; }
        .dark .scanner-dialog { background: #18181b; color: #fff; }
    </style>
    <dialog
        x-ref="dialog"
        x-on:close="stopCamera"
        aria-label="{{ $label }}"
        class="scanner-dialog"
    >
        <p style="margin-bottom: .75rem">{{ $instructions }}</p>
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
