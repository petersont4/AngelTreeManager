<?php

namespace App\Filament;

use App\Filament\Pages\DefaultColors;
use App\Filament\Resources\ForgottenAngels\ForgottenAngelResource;
use App\Filament\Resources\Households\HouseholdResource;
use App\Filament\Resources\Locations\LocationResource;
use App\Filament\Resources\ProgramYears\ProgramYearResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Tags\TagResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Child;
use App\Models\ForgottenAngelTag;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Wish;
use App\Support\PersonName;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\Contracts\GlobalSearchProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What the search bar at the top of every page finds.
 *
 * Filament's own version searches one resource at a time. Ours also finds children and
 * settings, which have no resource, and keeps to the current year. Each group is left out
 * for people whose permission level does not include it.
 */
class TopSearch implements GlobalSearchProvider
{
    /** The most results shown in one group. */
    private const LIMIT = 50;

    public function getResults(string $query): GlobalSearchResults
    {
        $year = ProgramYear::current();

        // The search bar leaves out empty groups.
        return GlobalSearchResults::make()
            ->category('Children', $year ? $this->children($year, $query) : [])
            ->category('Households', $year ? $this->households($year, $query) : [])
            ->category('Tags', $year ? $this->tags($year, $query) : [])
            ->category('Forgotten Angel tags', $year ? $this->forgottenAngelTags($year, $query) : [])
            ->category('Locations', $this->fromResource(LocationResource::class, $query))
            ->category('Users', $this->fromResource(UserResource::class, $query))
            ->category('Settings', $this->settings($query));
    }

    /** @return Collection<int, GlobalSearchResult> */
    private function children(ProgramYear $year, string $search): Collection
    {
        if (! HouseholdResource::canGloballySearch()) {
            return collect();
        }

        return Child::query()
            ->with('household.programYear')
            ->where('program_year_id', $year->id)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => PersonName::search($query, $search))
                ->orWhere(fn (Builder $query) => $query->whereFullNumber($search)))
            ->orderBy('number')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Child $child) => new GlobalSearchResult(
                title: $child->name ?: 'No name yet',
                url: HouseholdResource::getUrl('view', ['record' => $child->household]),
                details: array_filter(['Number' => $child->full_number, 'Guardian' => $child->household->guardian_name]),
            ));
    }

    /** @return Collection<int, GlobalSearchResult> */
    private function households(ProgramYear $year, string $search): Collection
    {
        if (! HouseholdResource::canGloballySearch()) {
            return collect();
        }

        return $year->households()
            ->with(['programYear', 'children', 'householdMembers', 'allPrintRuns'])
            ->search($search)
            ->orderBy('number')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Household $household) => new GlobalSearchResult(
                title: HouseholdResource::getRecordTitle($household),
                url: HouseholdResource::getUrl('view', ['record' => $household]),
                details: array_filter([
                    'Guardian' => $household->guardian_name,
                    'Children' => $household->children->pluck('name')->filter()->join(', '),
                    'Others' => $household->householdMembers
                        ->map(fn (HouseholdMember $member) => trim("{$member->first_name} {$member->last_name}"))
                        ->filter()
                        ->join(', '),
                    'Note' => PrintRun::whyOutdated($household, $search),
                ]),
            ));
    }

    /**
     * By number or code only: a wish such as "Art set" is on too many tags to be useful here.
     *
     * @return Collection<int, GlobalSearchResult>
     */
    private function tags(ProgramYear $year, string $search): Collection
    {
        if (! TagResource::canGloballySearch()) {
            return collect();
        }

        return Wish::query()
            ->with(['child.household.programYear', 'allPrintRuns.location'])
            ->readyForTags()
            ->forYear($year)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->whereCode($search))
                ->orWhereHas('child', fn (Builder $query) => $query->whereFullNumber($search)))
            ->orderBy(Child::query()->select('number')->whereColumn('children.id', 'wishes.child_id'))
            ->orderBy('position')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Wish $wish) => new GlobalSearchResult(
                title: "Tag for {$wish->child->full_number}",
                url: TagResource::getGlobalSearchResultUrl($wish),
                details: array_filter([
                    'Wish' => $wish->description,
                    'Sent to' => $wish->allPrintRuns->first(fn (PrintRun $run) => ! $run->isCancelled())?->location->name ?? 'Not printed yet',
                    'Note' => PrintRun::whyOutdated($wish, $search),
                ]),
            ));
    }

    /**
     * By code only, like the other tags.
     *
     * @return Collection<int, GlobalSearchResult>
     */
    private function forgottenAngelTags(ProgramYear $year, string $search): Collection
    {
        if (! ForgottenAngelResource::canGloballySearch()) {
            return collect();
        }

        return ForgottenAngelTag::query()
            ->with('forgottenAngel.printRun.location')
            ->whereCode($search)
            ->whereHas('forgottenAngel', fn (Builder $query) => $query->forYear($year))
            ->get()
            ->map(fn (ForgottenAngelTag $tag) => new GlobalSearchResult(
                title: 'Forgotten Angel tag',
                url: ForgottenAngelResource::getUrl(parameters: ['search' => $tag->tag_code]),
                details: array_filter([
                    'For' => $tag->forgottenAngel->person(),
                    'Wish' => $tag->forgottenAngel->wish,
                    'Sent to' => $tag->forgottenAngel->printRun->location->name,
                    'Received' => $tag->received_at?->format('M j, Y'),
                    'Note' => $tag->forgottenAngel->printRun->isCancelled() ? 'This tag\'s printing was cancelled.' : null,
                ]),
            ));
    }

    /** @return Collection<int, GlobalSearchResult> */
    private function settings(string $search): Collection
    {
        // Each page with other words people may look for.
        $pages = collect([
            ['Program years', 'yearly setup set up new year settings dates deadlines registration pickup days hours appointments age limit', ProgramYearResource::getUrl(), ProgramYearResource::canViewAny()],
            ['Permission levels', 'permissions roles access settings', RoleResource::getUrl(), RoleResource::canViewAny()],
            ['Paper measurements', 'tag tags size settings print test sheet', TagResource::getUrl(parameters: ['action' => 'paperMeasurements']), auth()->user()->can('create', PrintRun::class)],
            ['Colors', 'theme look settings', Filament::getProfileUrl().'#colors', true],
            ['Default colors', 'theme look settings site setup', DefaultColors::getUrl(), DefaultColors::canAccess()],
            ['Your account', 'profile name username email password settings', Filament::getProfileUrl(), true],
        ])
            ->filter(fn (array $page) => $page[3] && Str::containsAll("{$page[0]} {$page[1]}", preg_split('/\s+/u', $search), ignoreCase: true))
            ->map(fn (array $page) => new GlobalSearchResult(title: $page[0], url: $page[2]));

        return $pages
            ->concat($this->fromResource(ProgramYearResource::class, $search, 'Program year'))
            ->concat($this->fromResource(RoleResource::class, $search, 'Permission level'));
    }

    /**
     * Filament's own search of one resource, which looks at its $recordTitleAttribute.
     *
     * @param  class-string<\Filament\Resources\Resource>  $resource
     * @return Collection<int, GlobalSearchResult>
     */
    private function fromResource(string $resource, string $search, ?string $type = null): Collection
    {
        if (! $resource::canGloballySearch()) {
            return collect();
        }

        return $resource::getGlobalSearchResults($search)
            ->map(fn (GlobalSearchResult $result) => $type
                ? new GlobalSearchResult(title: "{$type}: {$result->title}", url: $result->url)
                : $result)
            ->toBase();
    }
}
