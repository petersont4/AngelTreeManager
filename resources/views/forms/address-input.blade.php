{{--
    Adds a list of suggestions to App\Filament\Forms\AddressInput. The styles are in theme.blade.php.
    Without an answer from the server there is no list, and the box works like any other.
--}}
<div
    class="address-input"
    x-id="['suggestion']"
    x-data="{
        suggestions: [],
        highlighted: null,
        timer: null,
        request: null,
        top: 0,

        typing(input) {
            this.close()
            const typed = input.value.trim()

            // Too little to go on, such as only a house number.
            if (typed.length < 6 || ! /\p{L}{2}/u.test(typed)) return

            // Wait for a pause in the typing, so the address service gets few questions.
            this.timer = setTimeout(() => this.search(input, typed), 500)
        },

        async search(input, typed) {
            const request = this.request = new AbortController()

            try {
                const response = await fetch(@js(route('filament.admin.address-suggestions')) + '?' + new URLSearchParams({ typed }), {
                    headers: { Accept: 'application/json' },
                    signal: request.signal,
                })
                const suggestions = response.ok ? await response.json() : []

                if (request.signal.aborted || document.activeElement !== input) return

                const box = input.closest('.fi-input-wrp')
                this.top = box.getBoundingClientRect().bottom - this.$root.getBoundingClientRect().top + 4
                this.suggestions = suggestions
            } catch {
                // No connection, or more was typed. The address can still be typed by hand.
            }
        },

        close() {
            clearTimeout(this.timer)
            this.request?.abort()
            this.suggestions = []
            this.highlighted = null
        },

        pick(suggestion) {
            this.close()
            $wire.callSchemaComponentMethod(@js($key), 'pickSuggestion', { suggestion })
        },

        move(step) {
            const count = this.suggestions.length
            this.highlighted = this.highlighted === null ? (step > 0 ? 0 : count - 1) : (this.highlighted + step + count) % count
        },

        pressed(event) {
            if (! this.suggestions.length) return

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                this.move(event.key === 'ArrowDown' ? 1 : -1)
            } else if (event.key === 'Enter' && this.highlighted !== null) {
                this.pick(this.suggestions[this.highlighted])
            } else if (event.key === 'Escape') {
                this.close()
                event.stopPropagation() // Only close the list, not the popup it is in.
            } else {
                return
            }

            event.preventDefault()
        },
    }"
    x-on:input="typing($event.target)"
    x-on:keydown="pressed($event)"
    x-on:focusout="close()"
>
    {!! $input !!}

    <div
        class="address-suggestions"
        x-cloak
        x-show="suggestions.length"
        x-bind:style="{ top: top + 'px' }"
        {{-- Keep the cursor in the box, so that a click is not seen as leaving it. --}}
        x-on:mousedown.prevent
    >
        <ul id="{{ $id }}-suggestions" role="listbox" aria-label="Suggested addresses">
            <template x-for="(suggestion, index) in suggestions" x-bind:key="index">
                <li
                    role="option"
                    x-bind:id="$id('suggestion', index)"
                    x-bind:aria-selected="highlighted === index"
                    x-on:mousemove="highlighted = index"
                    x-on:click="pick(suggestion)"
                >
                    <span x-text="suggestion.address"></span>
                    <small x-text="[suggestion.city, (suggestion.state + ' ' + suggestion.zip).trim()].filter(Boolean).join(', ')"></small>
                    <small class="address-suggestions-note" x-show="! suggestion.number_is_known">This house number isn't on the map. Check the zip code.</small>
                </li>
            </template>
        </ul>
        {{-- OpenStreetMap's license asks for this. --}}
        <p>Addresses from <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener" tabindex="-1">© OpenStreetMap contributors</a></p>
    </div>
</div>
