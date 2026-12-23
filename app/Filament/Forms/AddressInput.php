<?php

namespace App\Filament\Forms;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Components\Attributes\ExposedLivewireMethod;
use Illuminate\Support\Str;

/**
 * A text box that suggests addresses while somebody types. Picking one is never needed.
 *
 * A picked address also fills in the boxes next to it for the city, state and zip code, which
 * come from AddressFields.
 */
class AddressInput extends TextInput
{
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
     * What the suggestion leaves out becomes empty, so that nothing stays behind from another
     * address. Address 2 is not part of it.
     *
     * @param  array<string, mixed>  $suggestion
     */
    #[ExposedLivewireMethod]
    public function pickSuggestion(array $suggestion): void
    {
        if ($this->isDisabled()) {
            return;
        }

        $this->evaluate(function (Set $set) use ($suggestion) {
            foreach (['address', 'city', 'state', 'zip'] as $part) {
                $value = $suggestion[$part] ?? null;

                $set($part, is_string($value) && $value !== '' ? Str::limit($value, 255, '') : null);
            }
        });
    }
}
