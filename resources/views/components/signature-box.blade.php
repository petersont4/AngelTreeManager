{{--
    A box to sign in with a finger, a pen or the mouse. After each line it puts the signature, as a PNG picture written
    as a data: address, in the Livewire property named in "property". Nothing is sent until the page saves.
    A signature that is already there is shown, and "Clear" starts over.
--}}
@props(['property', 'label'])

<div
    {{ $attributes }}
    wire:ignore
    x-data="{
        saved: $wire.get(@js($property)),
        isEmpty: true,
        pen: null,
        last: null,

        init() {
            this.pen = this.$refs.canvas.getContext('2d')
            this.clearCanvas()
        },

        clearCanvas() {
            {{-- White paper and dark ink, also in dark mode, so the picture can be read anywhere. --}}
            this.pen.fillStyle = '#fff'
            this.pen.fillRect(0, 0, this.$refs.canvas.width, this.$refs.canvas.height)
            this.pen.strokeStyle = '#111827'
            this.pen.lineWidth = 5
            this.pen.lineCap = 'round'
            this.pen.lineJoin = 'round'
        },

        {{-- The canvas is drawn larger or smaller than it is, so turning the tablet keeps the signature. --}}
        point(event) {
            const box = this.$refs.canvas.getBoundingClientRect()

            return {
                x: (event.clientX - box.left) * this.$refs.canvas.width / box.width,
                y: (event.clientY - box.top) * this.$refs.canvas.height / box.height,
            }
        },

        start(event) {
            {{-- The rest of the hand can touch the screen too. Only the first touch writes. --}}
            if (this.saved || this.last || event.button > 0) return

            this.$refs.canvas.setPointerCapture(event.pointerId)
            this.last = { id: event.pointerId, ...this.point(event) }
        },

        move(event) {
            if (this.last?.id !== event.pointerId) return

            (event.getCoalescedEvents?.() ?? []).concat(event).forEach((step) => {
                const next = this.point(step)
                this.pen.beginPath()
                this.pen.moveTo(this.last.x, this.last.y)
                this.pen.lineTo(next.x, next.y)
                this.pen.stroke()
                this.last = { ...this.last, ...next }
                this.isEmpty = false
            })
        },

        stop(event) {
            if (this.last?.id !== event.pointerId) return

            this.last = null

            if (! this.isEmpty) $wire.set(@js($property), this.$refs.canvas.toDataURL('image/png'), false)
        },

        clear() {
            this.saved = null
            this.isEmpty = true
            this.clearCanvas()
            $wire.set(@js($property), null, false)
        },
    }"
>
    <div style="display: flex; justify-content: space-between; align-items: center; min-height: 2rem">
        <span class="fi-fo-field-label-content">{{ $label }}</span>
        <x-filament::link tag="button" type="button" color="gray" x-show="saved || ! isEmpty" x-on:click="clear()">Clear</x-filament::link>
    </div>
    <div style="position: relative; margin-top: .5rem; border: 1px solid var(--gray-400); border-radius: .5rem; overflow: hidden; background: #fff">
        <img x-show="saved" x-bind:src="saved" alt="The saved signature" style="display: block; width: 100%">
        <canvas
            x-ref="canvas"
            x-show="! saved"
            width="1000"
            height="400"
            role="img"
            aria-label="{{ $label }}"
            {{-- Without this, a finger scrolls the page instead of writing. --}}
            style="display: block; width: 100%; touch-action: none; cursor: crosshair"
            x-on:pointerdown.prevent="start($event)"
            x-on:pointermove="move($event)"
            x-on:pointerup="stop($event)"
            x-on:pointercancel="stop($event)"
        ></canvas>
        <div x-show="! saved" style="position: absolute; left: 6%; right: 6%; bottom: 20%; border-bottom: 2px solid #d1d5db; pointer-events: none"></div>
    </div>
</div>
