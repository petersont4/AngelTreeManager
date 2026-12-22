<?php

namespace App\Filament\Resources\Families\Schemas;

use App\Enums\Gender;
use App\Filament\Resources\Families\FamilyResource;
use App\Models\Child;
use App\Models\Family;
use App\Models\ProgramYear;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** The questions in the family interview. */
class FamilyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Registration')
                    ->columns(3)
                    ->columnSpanFull()
                    ->hiddenOn('create')
                    ->schema(self::registrationEntries()),
                Section::make('Family')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema(self::familyFields()),
                Section::make('Children')
                    ->description('Only the children who should get tags.')
                    ->columnSpanFull()
                    ->schema([self::childrenField()]),
                Section::make('Others in the household')
                    ->description('Anyone else who lives there. Leave out the guardian and the children above.')
                    ->columnSpanFull()
                    ->schema([self::householdMembersField()]),
                Section::make('Notes')
                    ->columnSpanFull()
                    ->schema([
                        Textarea::make('notes')
                            ->hiddenLabel()
                            ->rows(3),
                    ]),
            ]);
    }

    /** @return array<Component> */
    private static function registrationEntries(): array
    {
        return [
            TextEntry::make('full_number')
                ->label('Family number'),
            TextEntry::make('completed_at')
                ->label('Status')
                ->badge()
                ->state(fn (Family $record) => $record->isComplete() ? 'Finished' : 'Not finished')
                ->color(fn (Family $record) => $record->isComplete() ? 'success' : 'warning'),
            TextEntry::make('pickup_at')
                ->label('Pickup appointment')
                ->dateTime('D, M j, Y \a\t g:i A')
                ->placeholder('Given when the registration is finished'),
        ];
    }

    /** @return array<Component> */
    private static function familyFields(): array
    {
        return [
            Select::make('previous_family_id')
                ->label('Have they registered in an earlier year?')
                ->validationAttribute('earlier registration')
                ->placeholder('Search by name, phone or family number')
                ->helperText('This only links the two records. Nothing is copied from the old one.')
                ->searchable()
                ->getSearchResultsUsing(fn (string $search, $livewire) => self::earlierFamilies($livewire)
                    ->search($search)
                    ->limit(30)
                    ->get()
                    ->mapWithKeys(fn (Family $family) => [$family->id => self::describe($family)])
                    ->all())
                ->getOptionLabelUsing(fn ($value, $livewire) => ($family = self::earlierFamilies($livewire)->find($value))
                    ? self::describe($family)
                    : null)
                ->hintAction(Action::make('openEarlier')
                    ->label('Open the old record')
                    ->visible(fn (Get $get) => filled($get('previous_family_id')))
                    ->url(fn (Get $get) => FamilyResource::getUrl('view', ['record' => $get('previous_family_id')]))
                    ->openUrlInNewTab())
                ->live()
                // The children were matched to the family that is no longer selected.
                ->afterStateUpdated(function (Get $get, Set $set) {
                    foreach (array_keys($get('children') ?? []) as $key) {
                        $set("children.{$key}.previous_child_id", null);
                    }
                })
                ->columnSpanFull(),
            View::make('families.scan-id')
                ->hiddenOn('view')
                ->columnSpanFull(),
            TextInput::make('guardian_name')
                ->label('Guardian\'s name')
                ->validationAttribute('guardian\'s name')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
            self::neededToFinish(TextInput::make('address'))
                ->maxLength(255)
                ->columnSpanFull(),
            self::neededToFinish(TextInput::make('phone'))
                ->label('Phone number')
                ->tel()
                ->maxLength(255),
            TextInput::make('email')
                ->label('Email address')
                ->email()
                ->maxLength(255),
            Checkbox::make('id_checked')
                ->label('I checked the guardian\'s ID')
                ->accepted(fn ($livewire) => self::isFinishing($livewire))
                ->validationMessages(['accepted' => 'Check the guardian\'s ID before finishing.'])
                ->columnSpanFull(),
        ];
    }

    private static function childrenField(): Repeater
    {
        return Repeater::make('children')
            ->hiddenLabel()
            ->validationAttribute('children')
            ->relationship()
            ->columns(6)
            ->defaultItems(1)
            ->minItems(fn ($livewire) => self::isFinishing($livewire) ? 1 : 0)
            ->validationMessages(['min' => 'Add at least one child before finishing.'])
            ->addActionLabel('Add another child')
            ->deleteAction(fn (Action $action) => $action
                ->requiresConfirmation()
                ->hidden(function (array $arguments, Repeater $component): bool {
                    $child = $component->getItems()[$arguments['item'] ?? null]?->getRecord();

                    return $child instanceof Child && $child->hasPrintedTags();
                }))
            ->itemLabel(fn (Schema $item, array $state) => trim(
                ($item->getRecord() instanceof Child ? $item->getRecord()->full_number.' ' : '').($state['name'] ?? ''),
            ) ?: 'New child')
            ->schema([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->columnSpan(['default' => 'full', 'md' => 3]),
                self::neededToFinish(TextInput::make('age'))
                    ->integer()
                    ->minValue(0)
                    ->maxValue(99)
                    ->live(onBlur: true)
                    ->belowContent(fn (Get $get, $livewire) => self::isTooOld($get('age'), $livewire)
                        ? Text::make('Over the age limit of '.self::programYear($livewire)->child_age_limit)
                            ->color('warning')
                        : 'Use 0 for a baby under one')
                    ->columnSpan(['default' => 'full', 'md' => 1]),
                self::neededToFinish(Select::make('gender'))
                    ->options(Gender::class)
                    ->columnSpan(['default' => 'full', 'md' => 2]),
                self::neededToFinish(TextInput::make('shirt_size'))
                    ->placeholder('4T, Youth M')
                    ->maxLength(255)
                    ->columnSpan(['default' => 'full', 'md' => 2]),
                self::neededToFinish(TextInput::make('pants_size'))
                    ->maxLength(255)
                    ->columnSpan(['default' => 'full', 'md' => 2]),
                self::neededToFinish(TextInput::make('shoe_size'))
                    ->maxLength(255)
                    ->columnSpan(['default' => 'full', 'md' => 2]),
                Repeater::make('wishes')
                    ->markAsRequired()
                    ->relationship()
                    ->orderColumn('position')
                    ->reorderable(false)
                    ->defaultItems(Child::WISHES)
                    ->addable(false)
                    ->deletable(false)
                    ->grid(['default' => 1, 'md' => Child::WISHES])
                    ->helperText('Up to '.Child::WORDS_PER_WISH.' words each, such as "Red bicycle". Each wish is printed on its own tag.')
                    ->simple(
                        self::neededToFinish(TextInput::make('description'))
                            ->validationAttribute('wish')
                            ->maxLength(255)
                            ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                                if (count(preg_split('/\s+/u', trim($value))) > Child::WORDS_PER_WISH) {
                                    $fail('Use '.Child::WORDS_PER_WISH.' words or fewer.');
                                }
                            })
                            // Say so as soon as they leave the field, not only when saving.
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Page $livewire, TextInput $component) => $livewire->validateOnly($component->getStatePath())),
                    )
                    ->columnSpanFull(),
                Select::make('previous_child_id')
                    ->label('Which child were they in the old record?')
                    ->validationAttribute('child in the old record')
                    ->options(fn (Get $get) => Child::query()
                        ->where('family_id', $get('../../previous_family_id'))
                        ->orderBy('number')
                        ->pluck('name', 'id'))
                    ->visible(fn (Get $get) => filled($get('../../previous_family_id')))
                    // Saved while hidden too, so removing the family link also removes this one.
                    ->dehydratedWhenHidden()
                    ->columnSpanFull(),
            ]);
    }

    private static function householdMembersField(): Repeater
    {
        return Repeater::make('householdMembers')
            ->hiddenLabel()
            ->relationship()
            ->columns(6)
            ->defaultItems(0)
            ->addActionLabel('Add a person')
            ->schema([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->columnSpan(['default' => 'full', 'md' => 3]),
                TextInput::make('age')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(120)
                    ->columnSpan(['default' => 'full', 'md' => 1]),
                TextInput::make('relationship')
                    ->placeholder('Grandparent, partner')
                    ->maxLength(255)
                    ->columnSpan(['default' => 'full', 'md' => 2]),
                TextInput::make('phone')
                    ->label('Phone number')
                    ->tel()
                    ->maxLength(255)
                    ->columnSpan(['default' => 'full', 'md' => 3]),
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->maxLength(255)
                    ->columnSpan(['default' => 'full', 'md' => 3]),
                TextInput::make('address')
                    ->placeholder('Same as the family')
                    ->maxLength(255)
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Mark a field with a star, but only insist on an answer when finishing.
     *
     * @template T of \Filament\Forms\Components\Field
     *
     * @param  T  $field
     * @return T
     */
    private static function neededToFinish($field)
    {
        return $field
            ->markAsRequired()
            ->required(fn ($livewire) => self::isFinishing($livewire));
    }

    private static function isFinishing(Page $livewire): bool
    {
        return method_exists($livewire, 'isFinishing') && $livewire->isFinishing();
    }

    /** The year this family belongs to, or will belong to once it is saved. */
    private static function programYear(Page $livewire): ProgramYear
    {
        return $livewire->getRecord()?->programYear ?? ProgramYear::current();
    }

    private static function isTooOld(mixed $age, Page $livewire): bool
    {
        $limit = self::programYear($livewire)->child_age_limit;

        return $limit !== null && is_numeric($age) && $age > $limit;
    }

    /** @return Builder<Family> */
    private static function earlierFamilies(Page $livewire): Builder
    {
        return Family::query()
            ->with('programYear')
            ->withCount('children')
            ->whereHas('programYear', fn (Builder $query) => $query->where('year', '<', self::programYear($livewire)->year))
            ->latest('id');
    }

    private static function describe(Family $family): string
    {
        return collect([
            $family->full_number,
            $family->guardian_name,
            $family->phone,
            $family->children_count.' '.Str::plural('child', $family->children_count),
        ])->filter()->join(', ');
    }
}
