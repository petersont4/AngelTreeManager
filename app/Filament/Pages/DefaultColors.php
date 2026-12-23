<?php

namespace App\Filament\Pages;

use App\Filament\ColorSchemeField;
use App\Models\SiteSetting;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Where administrators choose the colors everyone starts with. People pick their own on their profile.
 *
 * @property-read Schema $form
 */
class DefaultColors extends Page
{
    protected static ?string $title = 'Default colors';

    protected static ?string $slug = 'default-colors';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?int $navigationSort = 5;

    protected static string|UnitEnum|null $navigationGroup = 'Site setup';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()->isAdministrator();
    }

    public function mount(): void
    {
        $this->form->fill(['color_scheme' => SiteSetting::current()->color_scheme]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                ColorSchemeField::make('color_scheme')->label('Site\'s default colors')->hiddenLabel(),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Site\'s default colors')
                ->description('The login page uses these, and so does everyone who hasn\'t picked their own on their profile. Click one to see how it looks, then save it.')
                ->aside()
                ->schema([EmbeddedSchema::make('form')])
                ->footer([
                    Actions::make([$this->saveAction()]),
                ]),
        ]);
    }

    private function saveAction(): Action
    {
        return Action::make('save')
            ->label('Save')
            ->requiresConfirmation()
            ->modalIconColor('warning')
            ->modalHeading('Change the colors for everyone?')
            ->modalDescription(fn () => self::warning())
            ->modalSubmitActionLabel('Change for everyone')
            ->action(function () {
                $scheme = $this->form->getState()['color_scheme'];
                $settings = SiteSetting::current();

                if ($scheme === $settings->color_scheme) {
                    Notification::make()
                        ->title('Nothing changed')
                        ->body('Those are already the site\'s default colors.')
                        ->send();

                    return;
                }

                $settings->changeColorScheme($scheme);

                // The preview already shows the new colors, so the page doesn't have to load again.
                Notification::make()->success()->title('The colors are changed for everyone')->send();
            });
    }

    private static function warning(): string
    {
        $count = User::query()->whereNotNull('color_scheme')->count();

        return 'Everyone gets the new default, and any colors people picked for themselves are replaced. This cannot be undone. '
            .match ($count) {
                0 => 'Right now, nobody has picked their own.',
                1 => 'Right now, 1 person has picked their own.',
                default => "Right now, {$count} people have picked their own.",
            };
    }
}
