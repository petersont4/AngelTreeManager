<?php

namespace App\Filament\Pages\Concerns;

use App\Models\ForgottenAngelTag;
use App\Models\PrintRun;
use App\Models\Wish;
use Illuminate\Support\Str;

/**
 * For a page that scans gift tags: finds the tag with the code in $code, or says why there is none.
 *
 * @property string $code
 */
trait FindsGiftTags
{
    /** The tag that was scanned, if it is one from the current year. */
    private function wish(): ?Wish
    {
        $wish = $this->code === '' ? null : Wish::findByTagCode($this->code);

        return $wish?->child->household->programYear->is_current ? $wish : null;
    }

    /** The Forgotten Angel tag that was scanned, if it is one from the current year. */
    private function forgottenAngelTag(): ?ForgottenAngelTag
    {
        $tag = $this->code === '' ? null : ForgottenAngelTag::findByCode($this->code);

        return $tag?->forgottenAngel->printRun->programYear->is_current ? $tag : null;
    }

    /** The printed copy of the tag that has the scanned code. */
    private function copy(Wish $wish): PrintRun
    {
        return $wish->allPrintRuns->firstWhere('pivot.tag_code', $this->code);
    }

    /** Why the code is not a gift tag of the current year. */
    private function explain(): string
    {
        $year = Wish::findByTagCode($this->code)?->child->household->programYear->year
            ?? ForgottenAngelTag::findByCode($this->code)?->forgottenAngel->printRun->programYear->year;

        return match (true) {
            $year !== null => "This gift tag is from {$year}, not from the current year.",
            Str::startsWith($this->code, 'BAG') && strlen($this->code) === 11 => 'This is a household\'s bag tag, not a gift tag.',
            Str::startsWith($this->code, ['APMT', 'FORM']) && strlen($this->code) === 12 => 'This is a household\'s appointment card, not a gift tag.',
            default => 'This is not the code of a gift tag. If it was typed, check it against the tag.',
        };
    }
}
