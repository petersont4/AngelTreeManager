{{-- Part of the CheckIn page. --}}
<div style="display: grid; gap: 1.25rem">
    @include('check-in.next')

    <x-scanner
        kind="code"
        label="Scan appointment cards"
        help="The camera stays open, so you can scan one household after another."
        instructions="Hold the barcode on the household's appointment card up to the camera."
        failed="No barcode could be read. Try again closer up, or type the code under the barcode."
        keep-open
        x-on:scanned="$wire.scan($event.detail)"
    >
        <div style="display: grid; gap: .75rem; margin-top: .75rem">
            @include('check-in.result')
            @include('check-in.next')
        </div>
    </x-scanner>

    <form wire:submit="submitTyped" style="display: flex; flex-wrap: wrap; align-items: end; gap: .75rem">
        <label style="flex: 1 1 14rem; max-width: 26rem">
            <span class="fi-fo-field-label-content">Or type the code. No card? Type a name or household number</span>
            <x-filament::input.wrapper style="margin-top: .5rem">
                <x-filament::input type="text" wire:model="typed" autocomplete="off" required />
            </x-filament::input.wrapper>
        </label>
        <x-filament::button type="submit" color="gray">Find</x-filament::button>
    </form>

    @if ($this->search !== '')
        <div>
            @if ($this->matches->isEmpty())
                <p>No finished registration this year matches "{{ $this->search }}".</p>
            @else
                <p>Matches for "{{ $this->search }}". Check that it is the right household first.</p>
                <ul class="check-in-matches">
                    @foreach ($this->matches as $household)
                        <li wire:key="match-{{ $household->id }}">
                            <span>
                                <strong>{{ $household->full_number }}, {{ $household->guardian_name }}</strong><br>
                                {{ $household->phone }} · Appointment {{ $household->pickup_at->format('D, M j, g:i A') }}
                            </span>
                            <x-filament::button wire:click="checkInHousehold({{ $household->id }})">Check in</x-filament::button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    @include('check-in.result')

    <style>
        .check-in-matches { margin-top: .5rem; max-width: 40rem; }
        .check-in-matches li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; padding: .75rem 0; border-top: 1px solid var(--gray-300); }
        .dark .check-in-matches li { border-color: var(--gray-700); }
        .check-in-result { padding: 1rem; border: 1px solid; border-left-width: .5rem; border-radius: .5rem; }
        .check-in-notice { width: fit-content; margin-top: .75rem; padding: .375rem .75rem; border-radius: .375rem; background: var(--warning-100); color: var(--warning-900); font-weight: 600; }
        .check-in-next { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem 1.5rem; padding-bottom: 1.25rem; border-bottom: 1px solid var(--gray-300); }
        .scanner-dialog .check-in-next { padding: 1rem 0 0; border-top: 1px solid var(--gray-300); border-bottom: 0; }
        .check-in-household { font-size: 1.75rem; line-height: 1.25; font-weight: 700; }
    </style>
</div>
