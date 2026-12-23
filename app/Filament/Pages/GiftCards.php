<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Models\Household;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

/** Pickup day: the households that were called up and still have to get their gift card and gifts. */
class GiftCards extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $navigationLabel = 'Gift cards';

    protected static ?string $title = 'Gift cards';

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        return auth()->user()->can(Permission::RunPickup->value);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Choose a household to give it its gift card and finish its pickup.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Household::query()
                // A checked ID goes first, the same as on the warehouse display.
                ->orderByRaw('case when pickup_id_checked_at is null then 1 else 0 end')
                ->calledUp()
                ->with(['programYear.giftCardAmounts', 'giftCard'])
                ->withCount(['children', 'householdMembers']))
            // Others are calling households up at the same time.
            ->poll('5s')
            ->paginated(false)
            ->stackedOnMobile()
            ->recordUrl(fn (Household $record) => PickUpBag::getUrl(['household' => $record]))
            ->emptyStateHeading('Nobody is called up')
            ->emptyStateDescription('Households appear here when they are called up.')
            ->emptyStateIcon(Heroicon::OutlinedCreditCard)
            ->columns([
                TextColumn::make('full_number')
                    ->label('Household')
                    ->weight('bold'),
                TextColumn::make('guardian_name')
                    ->label('Name')
                    ->wrap(),
                TextColumn::make('gift_card_amount')
                    ->label('Gift card')
                    ->state(fn (Household $record) => $record->giftCardAmount())
                    ->formatStateUsing(fn (float $state) => Money::format($state))
                    ->placeholder('None'),
                TextColumn::make('called_up_at')
                    ->label('Called up')
                    ->time('g:i A')
                    ->visibleFrom('md'),
                TextColumn::make('pickup_id_checked_at')
                    ->label('')
                    ->badge()
                    ->state(fn (Household $record) => $record->isPickupIdChecked() ? 'ID checked' : 'ID not checked')
                    ->color(fn (Household $record) => $record->isPickupIdChecked() ? 'success' : 'warning'),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Open')
                    ->color('gray')
                    ->button()
                    ->url(fn (Household $record) => PickUpBag::getUrl(['household' => $record])),
            ]);
    }
}
