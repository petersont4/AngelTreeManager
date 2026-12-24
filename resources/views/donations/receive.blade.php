{{-- The App\Filament\Pages\ReceiveDonations page. --}}
@use(App\Support\Barcode)
@php($when = fn ($date) => $date->format('M j, g:i A'))

<x-filament-panels::page>
    <style>
        .receive-stack { display: grid; gap: 1rem; }
        .receive-buttons { display: flex; flex-wrap: wrap; gap: .75rem; }
        .receive-buttons > * { flex: 1 1 12rem; min-height: 3.5rem; font-size: 1.125rem; }
        .receive-number { font-size: 2rem; line-height: 1.25; font-weight: 700; }
        .receive-wish { font-size: 1.5rem; line-height: 1.25; }
        .receive-details { display: flex; flex-wrap: wrap; gap: .25rem 1.5rem; }
    </style>

    @if (! $hasYear)
        <x-filament::section>
            There is no current program year. Gifts can be received once a year is set up.
        </x-filament::section>
    @else
        <div aria-live="polite" class="receive-stack">
            @if ($lastResult !== '')
                <x-filament::callout color="success" icon="heroicon-o-check-circle" :heading="$lastResult" />
            @endif

            @if ($problem)
                <x-filament::callout color="warning" icon="heroicon-o-exclamation-triangle" :heading="$problem" description="Nothing was marked." />
                <div class="receive-buttons">
                    <x-filament::button wire:click="next">Scan the next tag</x-filament::button>
                </div>
            @elseif ($forgottenAngelTag)
                @php($angel = $forgottenAngelTag->forgottenAngel)
                <x-filament::section>
                    <div class="receive-stack">
                        <div>
                            <p class="receive-number">Forgotten Angel</p>
                            <p class="receive-wish">{{ $angel->wish }}</p>
                        </div>
                        <p class="receive-details">
                            <span>{{ $angel->person() }}</span>
                            <span>Code: {{ Barcode::readable($code) }}</span>
                        </p>

                        @if ($forgottenAngelTag->received_at)
                            <x-filament::callout
                                color="warning"
                                icon="heroicon-o-exclamation-triangle"
                                heading="This gift was already received"
                                :description="$when($forgottenAngelTag->received_at).', by '.$forgottenAngelTag->receivedBy->name.'. It is not counted again.'"
                            />
                            <div class="receive-buttons">
                                <x-filament::button wire:click="next">Scan the next tag</x-filament::button>
                                <x-filament::button color="gray" wire:click="undo" wire:confirm="Mark this gift as not received?">That was a mistake, undo it</x-filament::button>
                            </div>
                        @else
                            @if ($isNotTaken)
                                <x-filament::callout
                                    color="warning"
                                    icon="heroicon-o-exclamation-triangle"
                                    heading="This tag was scanned as left over"
                                    description="If the gift is here, receive it. The tag then counts as taken."
                                />
                            @elseif ($angel->printRun->isCancelled())
                                <x-filament::callout
                                    color="warning"
                                    icon="heroicon-o-exclamation-triangle"
                                    heading="The printing of this tag was cancelled"
                                    description="If the gift is here, it can still be received."
                                />
                            @endif
                            <p>A spare gift, not meant for one particular child. It goes with the other spare gifts.</p>
                            <div class="receive-buttons">
                                <x-filament::button color="success" icon="heroicon-o-check" wire:click="complete">Received</x-filament::button>
                                <x-filament::button color="gray" wire:click="next">Skip</x-filament::button>
                            </div>
                        @endif
                    </div>
                </x-filament::section>
            @elseif ($wish)
                <x-filament::section>
                    <div class="receive-stack">
                        <div>
                            <p class="receive-number">{{ $wish->child->full_number }}</p>
                            <p class="receive-wish">{{ $wish->description }}</p>
                        </div>
                        <p class="receive-details">
                            <span>{{ collect([$wish->child->gender?->getLabel(), $wish->child->age === null ? null : "age {$wish->child->age}"])->filter()->join(', ') }}</span>
                            <span>Shirt: {{ $wish->child->shirt_size ?? '-' }}</span>
                            <span>Pants: {{ $wish->child->pants_size ?? '-' }}</span>
                            <span>Shoes: {{ $wish->child->shoe_size ?? '-' }}</span>
                            <span>Code: {{ Barcode::readable($code) }}</span>
                        </p>

                        @if ($received)
                            <x-filament::callout
                                color="warning"
                                icon="heroicon-o-exclamation-triangle"
                                heading="This gift was already received"
                                :description="$when($received->created_at).', by '.$received->user->name.($received->print_run_id === $copy->id ? '' : ', with another copy of this tag').'. It is not counted again.'"
                            />
                            <div class="receive-buttons">
                                <x-filament::button wire:click="next">Scan the next tag</x-filament::button>
                                <x-filament::button color="gray" wire:click="undo" wire:confirm="Mark this gift as not received?">That was a mistake, undo it</x-filament::button>
                            </div>
                        @else
                            @if ($copy->isCancelled())
                                <x-filament::callout
                                    color="warning"
                                    icon="heroicon-o-exclamation-triangle"
                                    heading="The printing of this tag was cancelled"
                                    :description="$newestCopy ? 'The current copy was sent to '.$newestCopy->location->name.'.' : 'If the gift is here, it can still be received.'"
                                />
                            @elseif (! $isNewestCopy)
                                <x-filament::callout
                                    color="warning"
                                    icon="heroicon-o-exclamation-triangle"
                                    heading="This tag was replaced"
                                    :description="'It was printed again on '.$when($newestCopy->created_at).' for '.$newestCopy->location->name.'. That tag may still be out, so another donor could buy this gift too.'"
                                />
                            @elseif ($isNotTaken)
                                <x-filament::callout
                                    color="warning"
                                    icon="heroicon-o-exclamation-triangle"
                                    heading="This tag was scanned as left over"
                                    description="If the gift is here, mark it complete. The tag then counts as taken."
                                />
                            @elseif ($needsReprint)
                                <x-filament::callout
                                    color="warning"
                                    icon="heroicon-o-exclamation-triangle"
                                    heading="This tag is waiting to be reprinted"
                                    :description="'Marked '.$when($needsReprint->created_at).' by '.$needsReprint->user->name.'. If the gift is complete now, mark it complete.'"
                                />
                            @endif

                            <div class="receive-buttons">
                                @if ($isNewestCopy)
                                    <x-filament::button color="success" icon="heroicon-o-check" wire:click="complete">Complete</x-filament::button>
                                    @unless ($needsReprint)
                                        <x-filament::button color="warning" icon="heroicon-o-printer" wire:click="needsReprint">Needs reprinted</x-filament::button>
                                    @endunless
                                @else
                                    <x-filament::button color="success" icon="heroicon-o-check" wire:click="complete">Receive the gift anyway</x-filament::button>
                                @endif
                                <x-filament::button color="gray" wire:click="next">Skip</x-filament::button>
                            </div>
                        @endif
                    </div>
                </x-filament::section>
            @endif
        </div>

        <x-filament::section>
            <div class="receive-stack">
                <x-scanner
                    kind="code"
                    label="Scan gift tags"
                    help="The camera opens again after each tag, until you press Done."
                    instructions="Hold the tag's barcode up to the camera."
                    failed="No barcode could be read. Try again closer up, or type the code under the barcode."
                    keep-open
                    x-on:scanned="pause(); $wire.lookUp($event.detail)"
                >
                    <p role="status" x-show="$wire.lastResult" x-text="$wire.lastResult" x-cloak style="margin-top: .75rem; font-weight: 600"></p>
                </x-scanner>
                <form wire:submit="lookUp($wire.typedCode)" style="display: flex; flex-wrap: wrap; align-items: end; gap: .75rem">
                    <label style="flex: 1 1 14rem; max-width: 22rem">
                        <span class="fi-fo-field-label-content">Or type the code under the barcode</span>
                        <x-filament::input.wrapper style="margin-top: .5rem">
                            <x-filament::input type="text" wire:model="typedCode" placeholder="XXXX-XXXX" autocomplete="off" maxlength="40" required />
                        </x-filament::input.wrapper>
                    </label>
                    <x-filament::button type="submit" color="gray">Look up</x-filament::button>
                </form>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
