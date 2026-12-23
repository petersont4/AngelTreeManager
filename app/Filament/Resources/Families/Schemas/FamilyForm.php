<?php

namespace App\Filament\Resources\Families\Schemas;

use App\Enums\Gender;
use App\Filament\Resources\Families\FamilyResource;
use App\Models\Child;
use App\Models\ChildNote;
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
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/** The questions in the family interview. */
class FamilyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Registration')
                    ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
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
                    ->description('Anyone else who lives at this address. Leave out the guardian and the children above.')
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
            TextEntry::make('previousFamily.full_number')
                ->label('Earlier record')
                ->visible(fn (?Family $record) => $record?->previous_family_id !== null)
                ->url(fn (Family $record) => FamilyResource::getUrl('view', ['record' => $record->previousFamily]))
                ->color('primary'),
        ];
    }

    /** @return array<Component> */
    private static function familyFields(): array
    {
        return [
            View::make('families.scan-id')
                ->hiddenOn('view')
                ->columnSpanFull(),
            TextInput::make('guardian_first_name')
                ->label('Guardian\'s first name')
                ->validationAttribute('guardian\'s first name')
                ->required()
                ->trim()
                ->maxLength(255),
            TextInput::make('guardian_last_name')
                ->label('Guardian\'s last name')
                ->validationAttribute('guardian\'s last name')
                ->required()
                ->trim()
                ->maxLength(255),
            self::neededToFinish(TextInput::make('guardian_relationship'))
                ->label('Relationship to the children')
                ->validationAttribute('relationship')
                ->placeholder('Mother, grandparent')
                ->maxLength(255),
            self::neededToFinish(TextInput::make('address'))
                ->maxLength(255)
                ->live(onBlur: true)
                ->belowContent(fn (Get $get, Page $livewire) => self::duplicateAddressWarning($get, $livewire))
                ->columnSpanFull(),
            TextInput::make('address_2')
                ->label('Address 2')
                ->placeholder('Apartment, unit or floor')
                ->maxLength(255)
                ->live(onBlur: true)
                ->columnSpanFull(),
            Grid::make(['default' => 1, 'sm' => 3])
                ->columnSpanFull()
                ->schema([
                    self::neededToFinish(TextInput::make('city'))
                        ->maxLength(255),
                    self::neededToFinish(TextInput::make('state'))
                        ->placeholder('Two letters')
                        ->alpha()
                        ->length(2)
                        ->dehydrateStateUsing(fn (?string $state) => $state === null ? null : Str::upper($state)),
                    self::neededToFinish(TextInput::make('zip'))
                        ->maxLength(10)
                        ->live(onBlur: true),
                ]),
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
                ($item->getRecord() instanceof Child ? $item->getRecord()->full_number.' ' : '').($state['first_name'] ?? '').' '.($state['last_name'] ?? ''),
            ) ?: 'New child')
            ->schema([
                TextInput::make('first_name')
                    ->required()
                    ->trim()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->columnSpan(['default' => 'full', 'md' => 3]),
                self::neededToFinish(TextInput::make('last_name'))
                    ->trim()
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
                    ->columnSpan(['default' => 'full', 'md' => 3]),
                self::neededToFinish(Select::make('gender'))
                    ->options(Gender::class)
                    ->columnSpan(['default' => 'full', 'md' => 3]),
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
                self::childNotesField(),
            ]);
    }

    private static function childNotesField(): Repeater
    {
        return Repeater::make('notes')
            ->relationship()
            ->defaultItems(0)
            ->addActionLabel('Add a note')
            ->deleteAction(fn (Action $action) => $action->requiresConfirmation())
            ->itemLabel(function (Schema $item) {
                $note = $item->getRecord();

                return $note instanceof ChildNote
                    ? collect([$note->created_at->format('M j, Y, g:i A'), $note->user?->name])->filter()->join(', ')
                    : 'New note';
            })
            ->schema([
                Textarea::make('body')
                    ->hiddenLabel()
                    ->validationAttribute('note')
                    ->required()
                    ->rows(2),
            ])
            ->columnSpanFull();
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

    /**
     * The address is what tells households apart, so a second family at the same one is probably a mistake.
     *
     * @return array<Component|Action>
     */
    private static function duplicateAddressWarning(Get $get, Page $livewire): array
    {
        $families = self::programYear($livewire)->familiesAt($get('address'), $get('address_2'), $get('zip'), except: $livewire->getRecord());

        if ($families->isEmpty()) {
            return [];
        }

        return [
            Text::make('This address is already registered this year:')
                ->color('warning'),
            ...$families->map(fn (Family $family) => Action::make("sameAddress{$family->id}")
                ->label("{$family->full_number}, {$family->guardian_name}")
                ->link()
                ->url(FamilyResource::getUrl('view', ['record' => $family]))
                ->openUrlInNewTab()),
        ];
    }

    private static function isTooOld(mixed $age, Page $livewire): bool
    {
        $limit = self::programYear($livewire)->child_age_limit;

        return $limit !== null && is_numeric($age) && $age > $limit;
    }
}
