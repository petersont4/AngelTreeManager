<?php

namespace App\Filament\Pages;

use App\Enums\ColorScheme;
use App\Models\SiteSetting;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * Where people pick their own colors, and administrators the site's default.
 *
 * @property-read Schema $form
 */
class Colors extends Page
{
    /** It is in the menu under the person's initials instead. */
    protected static bool $shouldRegisterNavigation = false;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** The page to go back to after saving. */
    #[Locked]
    public string $returnUrl = '';

    public function mount(): void
    {
        $previous = url()->previous();

        // Only pages of this site, and not this page itself.
        $this->returnUrl = Str::startsWith($previous, url('/').'/') && Str::before($previous, '?') !== self::getUrl()
            ? $previous
            : url('/');

        $this->form->fill(['color_scheme' => ColorScheme::current()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Your colors')
                    ->description('Click one to see how it looks, then save it. Only you see these. If an administrator changes the site\'s default colors, yours change to them too.')
                    ->schema([
                        self::schemeField()->hiddenLabel(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Save')->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $scheme = $this->form->getState()['color_scheme'];

        $user = auth()->user();
        $user->color_scheme = $scheme === SiteSetting::current()->color_scheme ? null : $scheme;
        $user->save();

        $this->goBackWithNotice('Your colors are saved');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('changeSiteDefault')
                ->label('Change the site\'s default')
                ->color('gray')
                ->visible(fn () => auth()->user()->isAdministrator())
                ->requiresConfirmation()
                ->modalIconColor('warning')
                ->modalHeading('Change the colors for everyone?')
                ->modalDescription(fn () => self::warning())
                ->fillForm(fn () => ['color_scheme' => SiteSetting::current()->color_scheme])
                ->schema([
                    self::schemeField()->label('Site\'s default colors'),
                ])
                ->modalSubmitActionLabel('Change for everyone')
                ->action(function (array $data) {
                    $settings = SiteSetting::current();

                    if ($data['color_scheme'] === $settings->color_scheme) {
                        Notification::make()
                            ->title('Nothing changed')
                            ->body('Those are already the site\'s default colors.')
                            ->send();

                        return;
                    }

                    $settings->changeColorScheme($data['color_scheme']);

                    $this->goBackWithNotice('The colors are changed for everyone');
                }),
        ];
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

    private static function schemeField(): Radio
    {
        return Radio::make('color_scheme')
            ->options(ColorScheme::options())
            ->enum(ColorScheme::class)
            ->required()
            ->extraAttributes(self::previewAttributes());
    }

    /**
     * Shows a choice on the screen as soon as it is clicked, without saving it.
     *
     * Every color on the page comes from the --primary-* variables, so changing those
     * in the browser recolors everything. Closing the window for the site's default
     * removes its field, and destroy() then puts back what was there before.
     *
     * @return array<string, string>
     */
    private static function previewAttributes(): array
    {
        $shades = [];

        foreach (ColorScheme::cases() as $scheme) {
            $shades[$scheme->value] = $scheme->shades();
        }

        return [
            'x-data' => '{
                schemes: '.Js::from($shades).',
                before: document.documentElement.style.cssText,
                preview(scheme) {
                    for (const [shade, color] of Object.entries(this.schemes[scheme])) {
                        document.documentElement.style.setProperty(`--primary-${shade}`, color)
                    }
                },
                destroy() {
                    document.documentElement.style.cssText = this.before
                },
            }',
            'x-on:change' => 'preview($event.target.value)',
        ];
    }

    /** The colors are part of the page itself, so a page has to load to show the saved ones. */
    private function goBackWithNotice(string $title): void
    {
        Notification::make()->success()->title($title)->send();

        $this->redirect($this->returnUrl);
    }
}
