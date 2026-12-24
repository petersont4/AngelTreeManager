<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Models\ProgramYear;
use App\Support\SeasonReport as Report;
use App\Support\TagResults;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * What came of a season, in numbers and charts. App\Support\SeasonReport counts everything.
 *
 * @property-read ProgramYear|null $programYear
 * @property-read Collection<int, int> $years
 */
class SeasonReport extends Page
{
    protected static ?string $slug = 'season-report';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartPie;

    /** Below the daily work, above the displays. */
    protected static ?int $navigationSort = 90;

    protected string $view = 'season-report.page';

    /** The chosen year, such as 2027. Empty for the current one. */
    #[Url]
    public ?string $year = null;

    public static function canAccess(): bool
    {
        return auth()->user()->can(Permission::ViewSeasonReport->value);
    }

    public function mount(): void
    {
        $this->year = $this->programYear?->year;
    }

    public function getTitle(): string|Htmlable
    {
        return trim("{$this->programYear?->year} season report");
    }

    public static function getNavigationLabel(): string
    {
        return 'Season report';
    }

    public function getSubheading(): ?string
    {
        // On paper it matters how old the numbers are.
        return $this->programYear ? 'Numbers as of '.now()->format('F j, Y, g:i A') : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print or save as PDF')
                ->icon(Heroicon::OutlinedPrinter)
                ->visible(fn () => $this->programYear !== null)
                ->alpineClickHandler('window.print()'),
        ];
    }

    /** @return Collection<int, int> */
    #[Computed]
    public function years(): Collection
    {
        return ProgramYear::query()->orderByDesc('year')->pluck('year');
    }

    /** A year that does not exist, such as from an old link, opens the current one. */
    #[Computed]
    public function programYear(): ?ProgramYear
    {
        return ProgramYear::query()->where('year', (int) $this->year)->first()
            ?? ProgramYear::current()
            ?? ProgramYear::query()->latest('year')->first();
    }

    protected function getViewData(): array
    {
        if ($this->programYear === null) {
            return ['tags' => null];
        }

        $report = new Report($this->programYear);
        $tags = $report->tags();
        $forgottenAngels = $report->forgottenAngels();

        return [
            'households' => $report->households(),
            'children' => $report->children(),
            'tags' => $tags,
            'substituted' => $report->substituted(),
            'locations' => $report->locations(),
            'forgottenAngels' => $forgottenAngels,
            // Donors don't sign up, so every gift that came back stands for one.
            'donors' => $tags->returned + $forgottenAngels->sum('returned'),
        ];
    }

    /**
     * The parts of a bar about tags. Each kind has the same color in every chart.
     *
     * @return list<array{label: string, count: int, color: string}>
     */
    public static function tagParts(TagResults $counts): array
    {
        return [
            ['label' => 'Returned', 'count' => $counts->returned, 'color' => 'blue'],
            ['label' => 'Taken, never returned', 'count' => $counts->neverReturned, 'color' => 'orange'],
            ['label' => 'Not taken', 'count' => $counts->notTaken, 'color' => 'aqua'],
            ['label' => 'Not returned, not known if taken', 'count' => $counts->unknown, 'color' => 'gray'],
        ];
    }

    /**
     * @param  array{registered: int, served: int}  $counts
     * @return list<array{label: string, count: int, color: string}>
     */
    public static function servedParts(array $counts): array
    {
        return [
            ['label' => 'Served', 'count' => $counts['served'], 'color' => 'blue'],
            ['label' => 'Not served', 'count' => $counts['registered'] - $counts['served'], 'color' => 'gray'],
        ];
    }

    public static function percent(int $part, int $whole): string
    {
        return $whole === 0 ? '0%' : round($part / $whole * 100).'%';
    }
}
