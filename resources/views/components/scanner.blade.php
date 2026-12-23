{{--
    A button that scans a barcode with the camera, beeps, and fires a "scanned" event with the result.

    kind: "id" or "code", see public/js/scanner.js, which reads the picture in the browser. The file input has no name
    and no wire:model, so nothing is sent to the server.
    icon-only: show just a barcode icon, and messages as notifications.
    start-now: open the camera as soon as the page has loaded.
    keep-open: go on scanning after each result, until the camera is closed. A code that is held up fires only once, and
    again after it was out of sight for a few seconds. With this:
    - The slot is shown under the video. It is drawn once, so fill it with Alpine, such as x-text="$wire.lastResult".
    - pause(), called in x-on:scanned, closes the window but leaves the camera on, to ask something on the page.
      A "resume-scanner" event, such as $this->dispatch('resume-scanner'), opens it again, unless it was not paused.
--}}
@props(['kind', 'label', 'instructions', 'failed', 'help' => '', 'done' => '', 'startNow' => false, 'iconOnly' => false, 'keepOpen' => false])

<div
    {{ $attributes }}
    wire:ignore
    x-on:resume-scanner.window="resume()"
    @if ($startNow) x-init="$nextTick(() => start())" @endif
    x-data="{
        busy: false,
        message: '',
        cameras: [],
        camera: '',
        stream: null,
        watching: null,
        isSlow: false,
        slowTimer: null,
        isPaused: false,
        lastCode: null,
        lastSeenAt: 0,

        load: () => import(@js(asset('js/scanner.js').'?v='.filemtime(public_path('js/scanner.js')))),

        start() {
            this.wakeSound().catch(() => {})
            // Browsers only allow live video on secure (https) pages.
            navigator.mediaDevices ? this.openCamera() : this.$refs.photo.click()
        },

        async openCamera() {
            this.message = ''
            this.$refs.dialog.open || this.$refs.dialog.showModal()
            this.stopCamera()
            this.isPaused = false
            const watching = this.watching = new AbortController()

            try {
                let stream = await this.getVideo(this.camera ? { deviceId: { exact: this.camera } } : { facingMode: 'environment' })
                this.cameras = (await navigator.mediaDevices.enumerateDevices()).filter((device) => device.kind === 'videoinput')

                // On iPhones with several lenses, only this camera changes to the lens that can focus up close.
                const closeUp = this.camera ? null : this.cameras.find((device) => /back (triple|dual wide) camera/i.test(device.label))

                if (closeUp && closeUp.label !== stream.getVideoTracks()[0].label) {
                    stream.getTracks().forEach((track) => track.stop())
                    stream = await this.getVideo({ deviceId: { exact: closeUp.deviceId } })
                }

                // Closed while the browser was still asking for permission.
                if (watching.signal.aborted) {
                    stream.getTracks().forEach((track) => track.stop())
                    return
                }

                this.stream = stream
                this.camera = stream.getVideoTracks()[0].getSettings().deviceId ?? ''
                this.$refs.video.srcObject = stream
                await this.$refs.video.play()

                await this.watch(watching)
            } catch (error) {
                this.fail(error, watching)
            }
        },

        async watch(watching) {
            const { watchCamera } = await this.load()
            this.hintWhenSlow(watching)

            while (! watching.signal.aborted) {
                const result = await watchCamera(@js($kind), this.$refs.video, watching.signal)

                if (! result) return

                if (! @js($keepOpen)) {
                    this.$refs.dialog.close()
                    this.finish(result)
                    return
                }

                const code = JSON.stringify(result)
                const isStillHeldUp = code === this.lastCode && Date.now() - this.lastSeenAt < 3000
                this.lastCode = code
                this.lastSeenAt = Date.now()

                if (! isStillHeldUp) {
                    this.hintWhenSlow(watching)
                    this.finish(result)
                }

                await new Promise((resolve) => setTimeout(resolve, 100))
            }
        },

        hintWhenSlow(watching) {
            clearTimeout(this.slowTimer)
            this.isSlow = false
            this.slowTimer = setTimeout(() => this.isSlow = ! watching.signal.aborted, 8000)
        },

        fail(error, watching) {
            if (watching.signal.aborted) return

            console.error(error)
            this.$refs.dialog.close()
            this.message = error.name === 'NotAllowedError'
                ? 'The browser is not allowed to use the camera. Allow it in the address bar and try again, or type it in.'
                : 'The camera could not be opened. Type it in instead.'
        },

        pause() {
            // Not open when the code came from a photo.
            if (! this.$refs.dialog.open) return

            this.isPaused = true
            this.watching?.abort()
            this.$refs.dialog.close()
        },

        async resume() {
            if (! this.isPaused) return

            // The browser stops the camera when a phone was locked, for example.
            if (! this.stream?.getVideoTracks().some((track) => track.readyState === 'live')) return this.openCamera()

            this.isPaused = false
            this.lastSeenAt = Date.now() // The last card may still be lying in front of the camera.
            const watching = this.watching = new AbortController()
            this.$refs.dialog.showModal()

            try {
                await this.$refs.video.play()
                await this.watch(watching)
            } catch (error) {
                this.fail(error, watching)
            }
        },

        // As sharp as the camera can: the bars on an ID are very narrow.
        getVideo: (which) => navigator.mediaDevices.getUserMedia({
            video: { width: { ideal: 3840 }, height: { ideal: 2160 }, ...which },
        }),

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

        // Browsers, and iPhones above all, only allow sound after a tap or while the camera is on. So this is called at
        // both moments, before there is anything to play. After that, the page may beep at any time.
        async wakeSound() {
            window.scannerSound ??= new AudioContext()
            await window.scannerSound.resume()
        },

        async beep() {
            const readAt = Date.now()

            try {
                await this.wakeSound()
            } catch {
                return // No sound on this device. The scan itself still counts.
            }

            // The browser held the sound back until a later tap, when a beep would only confuse.
            if (Date.now() - readAt > 500) return

            const sound = window.scannerSound
            const tone = new OscillatorNode(sound, { frequency: 1800 })
            const volume = new GainNode(sound, { gain: 0.5 })
            const end = sound.currentTime + 0.15

            // Fade out at the end, because a sudden stop makes a click.
            volume.gain.setValueAtTime(0.5, end - 0.03)
            volume.gain.linearRampToValueAtTime(0, end)
            tone.connect(volume).connect(sound.destination)
            tone.start()
            tone.stop(end)
        },

        finish(result) {
            this.beep()
            this.message = @js($done); // The semicolon is needed: PHP swallows a line break right after its closing tag.
            this.$dispatch('scanned', result)
        },

        destroy() {
            this.stopCamera()
        },
    }"
>
    <input type="file" accept="image/*" capture="environment" x-ref="photo" x-on:change="readPhoto" hidden aria-label="Photo of the barcode">
    @if ($iconOnly)
        {{-- Heroicons has no barcode, so this one is drawn here in the same style. --}}
        @php($barcode = new \Illuminate\Support\HtmlString('<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" stroke-linecap="round" aria-hidden="true"><path d="M3 5v14M6.5 5v14M14 5v14M21 5v14"/><path stroke-width="2.5" d="M10.25 5v14M17.5 5v14"/></svg>'))
        <x-filament::icon-button color="gray" :icon="$barcode" size="lg" :label="$label" x-on:click="start" x-bind:disabled="busy" x-effect="message && new FilamentNotification().title(message).warning().send()" />
    @else
        <x-filament::button color="gray" icon="heroicon-o-camera" x-on:click="start" x-bind:disabled="busy">
            <span x-text="busy ? 'Reading…' : @js($label)">{{ $label }}</span>
        </x-filament::button>
        <p class="fi-sc-text" style="margin-top: .5rem" role="status" x-text="message || @js($help)"></p>
    @endif

    <style>
        .scanner-dialog { margin: auto; width: min(48rem, 95vw); padding: 1.25rem; border: 0; border-radius: .75rem; background: #fff; color: #18181b; }
        .scanner-dialog select { max-width: 16rem; padding: .375rem .5rem; border: 1px solid #a1a1aa; border-radius: .5rem; background: inherit; }
        .dark .scanner-dialog { background: #18181b; color: #fff; }
    </style>
    <dialog
        x-ref="dialog"
        x-on:close="isPaused || stopCamera()"
        aria-label="{{ $label }}"
        x-on:playing.capture="wakeSound().catch(() => {})"
        class="scanner-dialog"
    >
        <p style="margin-bottom: .75rem">{{ $instructions }}</p>
        <video x-ref="video" muted playsinline style="display: block; width: 100%; min-height: 12rem; max-height: 60vh; border-radius: .5rem; background: #000"></video>
        {{ $slot }}
        <p x-show="isSlow" x-cloak role="status" style="margin-top: .75rem">Not reading it? If the picture is blurry, move it back until it is sharp. Good light helps, without a glare. A phone usually reads better than a laptop.</p>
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
            <x-filament::button color="gray" x-on:click="$refs.dialog.close()">{{ $keepOpen ? 'Done' : 'Cancel' }}</x-filament::button>
        </div>
    </dialog>
</div>
