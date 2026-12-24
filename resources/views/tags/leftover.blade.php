{{-- Part of the LeftoverTags page: the scanner, and what is special about the last tag. --}}
@use(App\Support\Barcode)

<div style="display: grid; gap: 1rem">
    <style>
        .leftover-buttons { display: flex; flex-wrap: wrap; gap: .75rem; }
        .leftover-buttons > * { flex: 1 1 12rem; min-height: 3.5rem; font-size: 1.125rem; }
    </style>

    <div aria-live="polite" style="display: grid; gap: 1rem">
        @if ($this->lastResult !== '')
            <x-filament::callout color="success" icon="heroicon-o-check-circle" :heading="$this->lastResult" />
        @endif

        @if ($notice)
            <x-filament::section>
                <div style="display: grid; gap: 1rem">
                    @if ($number)
                        <div>
                            <p style="font-size: 2rem; line-height: 1.25; font-weight: 700">{{ $number }}</p>
                            <p style="font-size: 1.5rem; line-height: 1.25">{{ $description }}</p>
                            <p>Code: {{ Barcode::readable($this->code) }}</p>
                        </div>
                    @endif

                    <x-filament::callout color="warning" icon="heroicon-o-exclamation-triangle" :heading="$notice['heading']" :description="$notice['body']" />

                    <div class="leftover-buttons">
                        @if ($notice['answer'] === 'goOn')
                            <x-filament::button wire:click="goOn">{{ $goOnLabel }}</x-filament::button>
                            <x-filament::button color="gray" wire:click="next">Skip</x-filament::button>
                        @elseif ($notice['answer'] === 'dispose')
                            <x-filament::button wire:click="dispose">Dispose of this one</x-filament::button>
                            <x-filament::button color="gray" wire:click="next">Skip</x-filament::button>
                        @else
                            <x-filament::button wire:click="next">Scan the next tag</x-filament::button>
                            @if ($notice['answer'] === 'undo')
                                <x-filament::button color="gray" wire:click="undo" wire:confirm="Take back that this tag was left over?">That was a mistake, undo it</x-filament::button>
                            @endif
                        @endif
                    </div>
                </div>
            </x-filament::section>
        @endif
    </div>

    <x-filament::section>
        <div style="display: grid; gap: 1rem">
            <p style="font-weight: 600">{{ $plan }}</p>
            <x-scanner
                kind="code"
                label="Scan leftover tags"
                help="The camera stays open for the next tag, until you press Done."
                instructions="Hold the tag's barcode up to the camera."
                failed="No barcode could be read. Try again closer up, or type the code under the barcode."
                keep-open
                x-on:scanned="$wire.scan($event.detail).then((isSaved) => isSaved || pause())"
            >
                <p role="status" x-show="$wire.lastResult" x-text="$wire.lastResult" x-cloak style="margin-top: .75rem; font-weight: 600"></p>
            </x-scanner>
            <form wire:submit="scan($wire.typedCode)" style="display: flex; flex-wrap: wrap; align-items: end; gap: .75rem">
                <label style="flex: 1 1 14rem; max-width: 22rem">
                    <span class="fi-fo-field-label-content">Or type the code under the barcode</span>
                    <x-filament::input.wrapper style="margin-top: .5rem">
                        <x-filament::input type="text" wire:model="typedCode" placeholder="XXXX-XXXX" autocomplete="off" maxlength="40" required />
                    </x-filament::input.wrapper>
                </label>
                <x-filament::button type="submit" color="gray">Save</x-filament::button>
            </form>
        </div>
    </x-filament::section>
</div>
