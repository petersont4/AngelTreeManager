<?php

namespace App\Filament\Resources\Families\Schemas;

use App\Enums\Gender;
use App\Filament\Forms\AddressInput;
use App\Filament\Resources\Families\FamilyResource;
use App\Filament\Resources\Tags\Actions\PrintSelectedTags;
use App\Models\Child;
use App\Models\Family;
use App\Models\Note;
use App\Models\ProgramYear;
use App\Support\Barcode;
use App\Support\Phone;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** The questions in the family interview. */
class FamilyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Registration')
                    ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                    ->columnSpanFull()
                    // The family's page starts with the pickup details, which say the same.
                    ->hidden(fn (?Family $record, string $operation) => $operation === 'create' || ($operation === 'view' && $record->isComplete()))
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
                Section::make()
                    ->columnSpanFull()
                    ->schema([self::registrationNote('Note about the family')]),
                Section::make('Changes')
                    ->description('What was changed after the registration was finished, newest first.')
                    ->columnSpanFull()
                    ->visible(fn (?Family $record, string $operation) => $operation === 'view' && $record->changeNotes->isNotEmpty())
                    ->schema(fn (?Family $record) => self::changeNotes($record)),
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
            TextEntry::make('paperForms.code')
                ->label('Appointment cards')
                ->listWithLineBreaks()
                ->formatStateUsing(fn (string $state) => Barcode::readable($state))
                ->placeholder('Not scanned yet'),
        ];
    }

    /** @return array<Component> */
    private static function changeNotes(?Family $family): array
    {
        return $family?->changeNotes()->with('user')->get()
            ->map(fn (Note $note) => TextEntry::make("change{$note->id}")
                ->label($note->created_at->format('M j, Y g:i A').($note->user ? " by {$note->user->name}" : ''))
                ->state(explode("\n", $note->body))
                ->listWithLineBreaks())
            ->all() ?? [];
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
                ->maxLength(255)
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Get $get, Set $set, ?string $state, ?string $old, string $operation) => self::fillInLastNames($get, $set, $state, $old, $operation)),
            self::neededToFinish(TextInput::make('guardian_relationship'))
                ->label('Relationship to the children')
                ->validationAttribute('relationship')
                ->placeholder('Mother, grandparent')
                ->maxLength(255),
            self::birthday('guardian_birthday')
                ->label('Guardian\'s birthday')
                ->validationAttribute('guardian\'s birthday')
                ->belowContent(fn (Get $get, Page $livewire) => self::describeAge($get('guardian_birthday'), $livewire)),
            self::neededToFinish(AddressInput::make('address'))
                ->fillUsing(fn (Set $set, array $address) => self::fillInAddress($set, $address))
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
            self::neededToFinish(self::phone()),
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
            ->itemLabel(fn (Schema $item, array $state) => blank($state['first_name'] ?? null) ? 'New child' : trim(
                ($item->getRecord() instanceof Child ? $item->getRecord()->full_number.' ' : '').$state['first_name'].' '.($state['last_name'] ?? ''),
            ))
            ->schema([
                TextInput::make('first_name')
                    ->required()
                    ->trim()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->columnSpan(['default' => 'full', 'md' => 3]),
                self::neededToFinish(self::lastName())
                    ->live(onBlur: true)
                    ->columnSpan(['default' => 'full', 'md' => 3]),
                self::neededToFinish(self::birthday())
                    ->belowContent(fn (Get $get, Page $livewire) => self::describeAge($get('birthday'), $livewire, self::programYear($livewire)->child_age_limit))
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
                            ->afterStateUpdated(fn (Page $livewire, TextInput $component) => $livewire->validateOnly($component->getStatePath()))
                            // Only when viewing: while editing, the tag would not show what is typed but not saved yet.
                            ->afterContent(fn (string $operation) => $operation === 'view' ? PrintSelectedTags::again() : null),
                    )
                    ->columnSpanFull(),
                self::registrationNote('Note about this child'),
            ]);
    }

    /** One note, for the family or a child. Clearing the box deletes the note. */
    private static function registrationNote(string $label): Group
    {
        return Group::make([
            Textarea::make('body')
                ->label($label)
                ->rows(2),
        ])
            ->relationship('registrationNote', condition: fn (?array $state) => filled($state['body'] ?? null))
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
                TextInput::make('first_name')
                    ->required()
                    ->trim()
                    ->maxLength(255)
                    ->columnSpan(['default' => 'full', 'md' => 3]),
                self::lastName()
                    ->columnSpan(['default' => 'full', 'md' => 3]),
                self::birthday()
                    ->belowContent(fn (Get $get, Page $livewire) => self::describeAge($get('birthday'), $livewire))
                    ->columnSpan(['default' => 'full', 'md' => 2]),
                TextInput::make('relationship')
                    ->placeholder('Grandparent, partner')
                    ->maxLength(255)
                    ->columnSpan(['default' => 'full', 'md' => 4]),
                self::phone()
                    ->columnSpan(['default' => 'full', 'md' => 3]),
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->maxLength(255)
                    ->columnSpan(['default' => 'full', 'md' => 3]),
            ]);
    }

    /** The last name of a child or household member, which starts out as the guardian's. */
    private static function lastName(): TextInput
    {
        return TextInput::make('last_name')
            ->trim()
            ->maxLength(255)
            ->default(fn (Get $get) => $get('../../guardian_last_name'))
            // Select the whole name, so that typing replaces it.
            ->extraInputAttributes(['x-on:focus' => '$el.select()']);
    }

    /** Typed as (555)555-0100: the brackets and the dash fill themselves in. */
    private static function phone(): TextInput
    {
        return TextInput::make('phone')
            ->label('Phone number')
            ->tel()
            ->placeholder('(xxx)xxx-xxxx')
            // Not Filament's mask(): that moves the cursor to the end when a digit in the middle is corrected.
            ->extraAttributes(['x-on:input.capture' => <<<'JS'
                const input = $event.target;
                const digitsIn = (text) => text.replace(/\D/g, '');
                let digits = digitsIn(input.value);
                let beforeCursor = digitsIn(input.value.slice(0, input.selectionStart)).length;

                // A country code, as in a pasted +1 555-555-0100. No area code starts with 1.
                if (digits.startsWith('1')) {
                    digits = digits.slice(1);
                    beforeCursor--;
                }

                const [area, middle, end] = [digits.slice(0, 3), digits.slice(3, 6), digits.slice(6, 10)];
                input.value = (area && '(' + area) + (middle && ')' + middle) + (end && '-' + end);

                let cursor = 0;
                while (beforeCursor > 0 && cursor < input.value.length) {
                    if (/\d/.test(input.value[cursor++])) beforeCursor--;
                }
                input.setSelectionRange(cursor, cursor);
                JS])
            ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                if (! preg_match('/^\(\d{3}\)\d{3}-\d{4}$/', Phone::format($value))) {
                    $fail('Enter all 10 digits, with the area code.');
                }
            });
    }

    private static function birthday(string $name = 'birthday'): DatePicker
    {
        return DatePicker::make($name)
            ->minDate('1900-01-01')
            ->maxDate(today())
            ->validationMessages([
                'after_or_equal' => 'Check the year of this birthday.',
                'before_or_equal' => 'A birthday cannot be in the future.',
            ])
            ->live(onBlur: true);
    }

    /** The age, so that staff can see whether they typed the right birthday, with a warning if it is over the limit. */
    private static function describeAge(?string $birthday, Page $livewire, ?int $limit = null): ?Text
    {
        $date = rescue(fn () => blank($birthday) ? null : Carbon::parse($birthday), report: false);

        // Leave out a year that is still being typed, such as 0201.
        if ($date === null || $date->year < 1900 || $date->isFuture()) {
            return null;
        }

        $age = self::programYear($livewire)->ageOf($date);
        $text = $age === 0 ? 'Under one year old' : "{$age} ".Str::plural('year', $age).' old';

        return $limit !== null && $age > $limit
            ? Text::make("{$text}, over the age limit of {$limit}")->color('warning')
            : Text::make($text);
    }

    /**
     * Give the guardian's last name to everyone who has none yet. During the first
     * interview, also correct those who still have the name it was changed from.
     */
    private static function fillInLastNames(Get $get, Set $set, ?string $name, ?string $oldName, string $operation): void
    {
        foreach (['children', 'householdMembers'] as $list) {
            foreach ($get($list) ?? [] as $key => $person) {
                $current = $person['last_name'] ?? null;

                if (blank($current) || ($operation === 'create' && $current === $oldName)) {
                    $set("{$list}.{$key}.last_name", $name);
                }
            }
        }
    }

    /**
     * Fill in a suggested address. What the suggestion leaves out becomes empty, so that
     * nothing stays behind from another address. Address 2 is not part of it.
     *
     * @param  array<string, string>  $address
     */
    private static function fillInAddress(Set $set, array $address): void
    {
        foreach ($address as $field => $value) {
            $set($field, $value === '' ? null : $value);
        }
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
                ->label($family->guardian_name)
                ->link()
                ->extraAttributes(['style' => 'text-decoration: underline'])
                ->url(FamilyResource::getUrl('view', ['record' => $family]))
                ->openUrlInNewTab()),
        ];
    }
}
