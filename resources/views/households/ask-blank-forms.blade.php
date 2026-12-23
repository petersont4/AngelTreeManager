{{-- An ordinary form, because browsers block a new tab that opens after a Livewire request. --}}
<form
    method="post"
    action="{{ route('filament.admin.households.blank-forms.store') }}"
    target="_blank"
    x-on:submit="setTimeout(() => $wire.unmountAction())"
    style="display: grid; gap: 1rem"
>
    @csrf
    <label>
        <span class="fi-fo-field-label-content">How many cards do you need?</span>
        <x-filament::input.wrapper style="margin-top: .5rem">
            <x-filament::input type="number" name="count" value="50" min="1" max="{{ App\Http\Controllers\BlankFormsController::MOST }}" required autofocus />
        </x-filament::input.wrapper>
    </label>
    <p class="fi-sc-text">Two are printed on each sheet. Every card gets its own barcode, so print new ones here instead of photocopying.</p>
    <div>
        <x-filament::button type="submit">Make the cards</x-filament::button>
    </div>
</form>
