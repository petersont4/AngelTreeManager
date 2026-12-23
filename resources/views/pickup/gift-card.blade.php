{{-- Part of the PickUpBag page. --}}
<div style="display: grid; gap: 1.25rem">
    <label style="max-width: 14rem">
        <span class="fi-fo-field-label-content">Last 4 digits of the gift card</span>
        <x-filament::input.wrapper style="margin-top: .5rem" :valid="! $errors->has('lastFour')">
            <x-filament::input
                type="text"
                wire:model="lastFour"
                inputmode="numeric"
                maxlength="4"
                autocomplete="off"
                style="font-size: 1.5rem; letter-spacing: .25em"
                x-on:input="$el.value = $el.value.replace(/\D/g, '')"
            />
        </x-filament::input.wrapper>
        @error('lastFour') <p class="gift-card-error" role="alert">{{ $message }}</p> @enderror
    </label>
    <div>
        <x-signature-box property="signature" label="Signature" style="max-width: 44rem" />
        @error('signature') <p class="gift-card-error" role="alert">{{ $message }}</p> @enderror
    </div>

    <style>
        .gift-card-error { margin-top: .5rem; font-size: .875rem; color: var(--danger-600); }
        .dark .gift-card-error { color: var(--danger-400); }
    </style>
</div>
