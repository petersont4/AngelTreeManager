<?php

namespace App\Filament\Forms;

use App\Support\AddressSearch;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Support\Components\Attributes\ExposedLivewireMethod;
use Illuminate\Support\Str;

/**
 * A text box that suggests addresses while somebody types. Picking one is never needed.
 *
 * Normally the whole address goes into this box. A form with separate boxes for the city,
 * state and zip code says what to do with a picked address in fillUsing().
 */
class AddressInput extends TextInput
{
    protected ?Closure $fillUsing = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->maxLength(255);
        // The browser's own suggestions would cover ours.
        $this->autocomplete('off');
        // For screen readers. The names come from resources/views/forms/address-input.blade.php.
        $this->extraInputAttributes(fn () => $this->isDisabled() ? [] : [
            'role' => 'combobox',
            'aria-autocomplete' => 'list',
            'aria-controls' => "{$this->getId()}-suggestions",
            'x-bind:aria-expanded' => 'suggestions.length > 0',
            'x-bind:aria-activedescendant' => "highlighted === null ? null : \$id('suggestion', highlighted)",
        ]);
    }

    /** @param  Closure  $callback  Gets $address, with the keys address, city, state and zip. */
    public function fillUsing(Closure $callback): static
    {
        $this->fillUsing = $callback;

        return $this;
    }

    public function toEmbeddedHtml(): string
    {
        $input = parent::toEmbeddedHtml();

        return $this->isDisabled() ? $input : view('forms.address-input', [
            'input' => $input,
            'id' => $this->getId(),
            'key' => $this->getKey(),
        ])->render();
    }

    /**
     * Called by the browser when a suggestion is picked. It only fills in the form, like typing does.
     *
     * @param  array<string, mixed>  $suggestion
     */
    #[ExposedLivewireMethod]
    public function pickSuggestion(array $suggestion): void
    {
        if ($this->isDisabled()) {
            return;
        }

        $address = collect(['address', 'city', 'state', 'zip'])
            ->mapWithKeys(fn (string $part) => [$part => is_string($suggestion[$part] ?? null) ? Str::limit($suggestion[$part], 255, '') : ''])
            ->all();

        if ($this->fillUsing) {
            $this->evaluate($this->fillUsing, ['address' => $address]);
        } else {
            $this->state(collect([$address['address'], $address['city'], trim("{$address['state']} {$address['zip']}")])->filter()->join(', '));
        }

        if (is_numeric($suggestion['latitude'] ?? null) && is_numeric($suggestion['longitude'] ?? null)) {
            AddressSearch::preferAreaOf((float) $suggestion['latitude'], (float) $suggestion['longitude']);
        }
    }
}
