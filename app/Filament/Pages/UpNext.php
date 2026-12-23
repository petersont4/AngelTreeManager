<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Models\Family;
use App\Models\PaperForm;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

/** Pickup day: who to call next, and the scan that calls a family up. */
class UpNext extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?string $navigationLabel = 'Up next';

    protected static ?string $title = 'Up next';

    protected static ?int $navigationSort = 3;

    public string $typedCode = '';

    public static function canAccess(): bool
    {
        return auth()->user()->can(Permission::RunPickup->value);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Call the first family on the list, then scan its appointment card.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                View::make('pickup.scan-up-next'),
            ]),
            // The way back to a family's page after it was closed.
            Section::make('Called up, waiting for their bag')
                ->visible(fn () => Family::query()->calledUp()->exists())
                ->schema([
                    View::make('pickup.called-up')
                        ->viewData(['families' => Family::query()->calledUp()->with('programYear')->get()]),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Waiting')
            ->query(fn () => Family::query()->waiting()->with('programYear'))
            // Others are checking families in and calling them up at the same time.
            ->poll('5s')
            ->paginated(false)
            ->stackedOnMobile()
            ->emptyStateHeading('Nobody is waiting')
            ->emptyStateDescription('Families appear here when they are checked in.')
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)
            ->columns([
                TextColumn::make('full_number')
                    ->label('Family')
                    ->weight('bold'),
                TextColumn::make('guardian_name')
                    ->label('Name')
                    ->wrap(),
                TextColumn::make('pickup_at')
                    ->label('Appointment')
                    ->formatStateUsing(fn (Family $record) => $record->pickup_at->format($record->pickup_at->isToday() ? 'g:i A' : 'M j, g:i A')),
                TextColumn::make('checked_in_at')
                    ->label('Arrived')
                    ->time('g:i A')
                    ->visibleFrom('md'),
                TextColumn::make('arrived_late')
                    ->label('')
                    ->badge()
                    ->color('warning')
                    ->state(fn (Family $record) => $record->arrived_late ? 'Late' : null),
                TextColumn::make('bag_ready_at')
                    ->label('')
                    ->badge()
                    ->color('danger')
                    ->state(fn (Family $record) => $record->isBagReady() ? null : 'Bag not ready'),
            ])
            ->recordActions([
                Action::make('callUp')
                    ->label('Call up')
                    ->color('gray')
                    ->button()
                    ->authorize('callUp')
                    ->requiresConfirmation()
                    ->modalIcon(Heroicon::OutlinedMegaphone)
                    ->modalHeading(fn (Family $record) => "Call up {$record->full_number}, {$record->guardian_name}?")
                    ->modalDescription('For a family that lost its appointment card. Its bag number goes to the warehouse, the same as when the card is scanned.')
                    ->modalSubmitActionLabel('Call up')
                    ->action(fn (Family $record) => $this->callUp($record)),
            ]);
    }

    /** Call up the family that has this appointment card, scanned or typed. */
    public function callUpByCode(string $code): void
    {
        $this->typedCode = '';

        $form = PaperForm::findByCode($code);
        $family = $form?->family;

        match (true) {
            $form === null => $this->explain('That is not an appointment card', 'Scan the card the family got at registration. The code under its barcode starts with APMT.'),
            $family === null => $this->explain('That card has no family', 'It was printed, but never linked to a family. Find the family on the list and choose "Call up".'),
            ! $family->programYear->is_current => $this->explain('That card is from another year', "It belongs to {$family->full_number}, {$family->guardian_name}."),
            default => $this->callUp($family),
        };
    }

    private function callUp(Family $family): void
    {
        $this->authorize('callUp', $family);

        $name = "{$family->full_number}, {$family->guardian_name}";

        if ($family->callUp(auth()->user())) {
            Notification::make()
                ->success()
                ->title("{$family->full_number} is called up")
                ->body('Its number is on its way to the warehouse.')
                ->send();
        } elseif ($family->isPickedUp()) {
            Notification::make()
                ->warning()
                ->title('That family already has its bag')
                ->body("{$name} picked it up {$family->picked_up_at->format('M j \a\t g:i A')}.")
                ->send();
        } elseif ($family->isCalledUp()) {
            Notification::make()
                ->warning()
                ->title('That family was already called up')
                ->body("{$name} was called at {$family->called_up_at->format('g:i A')}.")
                ->send();
        } else {
            $this->explain('That family is not checked in', "Check in {$name} first. Nothing was sent to the warehouse.");

            return;
        }

        $this->redirect(PickUpBag::getUrl(['family' => $family]));
    }

    private function explain(string $title, string $body): void
    {
        Notification::make()->danger()->persistent()->title($title)->body($body)->send();
    }
}
