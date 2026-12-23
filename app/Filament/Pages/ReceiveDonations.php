<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Enums\TagStepType;
use App\Models\ForgottenAngelTag;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Wish;
use App\Support\Barcode;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * Checks in gifts as donors bring them back. Staff scan one gift tag after another, and
 * say for each whether it is complete or needs to be printed again.
 *
 * The tag of a spare gift, a Forgotten Angel tag, can only be received.
 *
 * What to show is worked out again from the scanned code each time the page is drawn, so
 * it stays right when someone else scans the same tag.
 */
class ReceiveDonations extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Receive donations';

    protected ?string $subheading = 'Scan the tag on each gift that comes back.';

    protected string $view = 'donations.receive';

    public string $typedCode = '';

    /** The code being looked at. Empty when ready for the next one. */
    #[Locked]
    public string $code = '';

    /** What was saved last. Also shown in the camera window. */
    #[Locked]
    public string $lastResult = '';

    public static function canAccess(): bool
    {
        return auth()->user()->can(Permission::ReceiveDonations->value);
    }

    /** A code was scanned or typed. */
    public function lookUp(string $code): void
    {
        abort_unless(static::canAccess(), 403);

        $this->code = Str::limit(Barcode::plain($code), 20, '') ?: '?';
        $this->reset('typedCode', 'lastResult');
    }

    public function complete(): void
    {
        $tag = $this->forgottenAngelTag();

        if ($tag === null) {
            $this->save(TagStepType::Received, 'complete');

            return;
        }

        $this->authorize('receive', $tag->forgottenAngel);

        // When someone else received it in the meantime, the page says so.
        if ($tag->receive(auth()->user())) {
            $this->next();
            $this->lastResult = "Forgotten Angel, {$tag->forgottenAngel->wish}: received. Put it with the spare gifts.";
        }
    }

    public function needsReprint(): void
    {
        $this->save(TagStepType::NeedsReprint, 'marked as needing a reprint');
    }

    private function save(TagStepType $type, string $result): void
    {
        $wish = $this->wish();

        // Someone else may have reprinted the tag in the meantime. The page then says so.
        if ($wish === null || ($type === TagStepType::NeedsReprint && ! $this->isNewestCopy($wish))) {
            return;
        }

        $this->authorize('receive', $wish);

        // When it was already saved, by someone else or a second tap, the page says so too.
        if ($wish->addStep($type, $this->copy($wish), auth()->user())) {
            $this->next();
            $this->lastResult = "{$wish->child->full_number}, {$wish->description}: {$result}.";
        }
    }

    /** The gift was marked complete by mistake. The page asks about the tag again. */
    public function undo(): void
    {
        $wish = $this->wish();

        if ($wish !== null) {
            $this->authorize('receive', $wish);
            $wish->cancelReceived();
        }

        $tag = $this->forgottenAngelTag();

        if ($tag !== null) {
            $this->authorize('receive', $tag->forgottenAngel);
            $tag->cancelReceived();
        }
    }

    /** Get ready for the next tag, and open the camera again if it was used for this one. */
    public function next(): void
    {
        $this->reset('code', 'lastResult');
        $this->dispatch('resume-scanner');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $wish = $this->wish();
        $forgottenAngelTag = $this->forgottenAngelTag();

        return [
            'hasYear' => ProgramYear::current() !== null,
            'wish' => $wish,
            'forgottenAngelTag' => $forgottenAngelTag,
            'problem' => $this->code !== '' && $wish === null && $forgottenAngelTag === null ? $this->explain() : null,
            'received' => $wish?->receivedStep(),
            'needsReprint' => $wish?->needsReprintStep(),
            'copy' => $wish ? $this->copy($wish) : null,
            'newestCopy' => $wish?->printRuns->first(),
            'isNewestCopy' => $wish && $this->isNewestCopy($wish),
        ];
    }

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

    private function isNewestCopy(Wish $wish): bool
    {
        return $this->copy($wish)->is($wish->printRuns->first());
    }

    /** Why the code is not a gift tag that can be received. */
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
