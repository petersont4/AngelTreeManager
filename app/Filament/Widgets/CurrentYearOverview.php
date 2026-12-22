<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ProgramYears\ProgramYearResource;
use App\Models\ProgramYear;
use Carbon\CarbonInterface;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** The key dates of the current year, shown on the dashboard. */
class CurrentYearOverview extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        return ProgramYearResource::canViewAny();
    }

    protected function getStats(): array
    {
        $year = ProgramYear::current();

        if ($year === null) {
            return [
                Stat::make('Current year', 'Not set up yet')
                    ->description(ProgramYearResource::canCreate() ? 'Click to set up a new year' : 'Ask an administrator to set up the year')
                    ->url(ProgramYearResource::canCreate() ? ProgramYearResource::getUrl('create') : null),
            ];
        }

        // The next pickup day, or the last one once they have all passed.
        $pickupDay = $year->pickupDays->firstWhere('date', '>=', today()) ?? $year->pickupDays->last();

        return [
            $this->dateStat("{$year->year} registration opens", $year->registration_opens_on),
            $this->dateStat('Gifts due back', $year->return_deadline),
            ...($pickupDay ? [$this->dateStat('Pickup', $pickupDay->date)] : []),
        ];
    }

    private function dateStat(string $label, CarbonInterface $date): Stat
    {
        $days = (int) today()->diffInDays($date);

        return Stat::make($label, $date->format('M j, Y'))
            ->description(match (true) {
                $days === 0 => 'Today',
                $days === 1 => 'Tomorrow',
                $days === -1 => 'Yesterday',
                $days > 0 => "In {$days} days",
                default => abs($days).' days ago',
            });
    }
}
