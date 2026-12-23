<?php

namespace App\Filament\Auth;

use App\Enums\ColorScheme;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Models\SiteSetting;
use App\Models\User;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Js;
use Illuminate\Validation\Rules\Password;

/**
 * Where people change their own details, password and colors. Each section saves on its own.
 *
 * "Your details" is Filament's own profile form, so its form() and save() are the
 * ones Filament provides. The other two sections are added here.
 *
 * @property-read Schema $form
 * @property-read Schema $passwordForm
 * @property-read Schema $colorsForm
 */
class EditProfile extends BaseEditProfile
{
    /** @var array<string, mixed>|null */
    public ?array $passwordData = [];

    /** @var array<string, mixed>|null */
    public ?array $colorsData = [];

    public function mount(): void
    {
        parent::mount();

        $this->passwordForm->fill();
        $this->colorsForm->fill(['color_scheme' => ColorScheme::current()]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->section('details', 'Your details', 'Your name, and what you log in with.', 'form', 'save'),
            $this->section('password', 'Password', 'Changing it logs you out everywhere else.', 'passwordForm', 'savePassword'),
            $this->section(
                'colors',
                'Colors',
                'Click one to see how it looks, then save it. Only you see these. If an administrator changes the site\'s default colors, yours change to them too.',
                'colorsForm',
                'saveColors',
                [$this->changeSiteDefaultAction()],
            ),
        ]);
    }

    /**
     * One section of the page: a form with a Save button of its own.
     *
     * @param  array<Action>  $extraActions
     */
    private function section(string $id, string $heading, string $description, string $form, string $saveMethod, array $extraActions = []): Component
    {
        return Form::make([
            Section::make($heading)
                ->id($id)
                ->description($description)
                ->aside()
                ->schema([EmbeddedSchema::make($form)])
                ->footer([
                    Actions::make([
                        Action::make($saveMethod)->label('Save')->submit($saveMethod),
                        ...$extraActions,
                    ]),
                ]),
        ])
            ->id("{$id}-form")
            ->livewireSubmitHandler($saveMethod);
    }

    // Your details

    public function form(Schema $schema): Schema
    {
        return $schema
            ->inlineLabel(false)
            ->components([
                $this->getNameFormComponent()->autofocus(false),
                UserForm::username()
                    ->autocomplete('username')
                    ->live(debounce: 500),
                UserForm::email()->live(debounce: 500),
                $this->getCurrentPasswordFormComponent(),
            ]);
    }

    /** Changing anything used to log in asks for the current password. */
    protected function getCurrentPasswordFormComponent(): Component
    {
        /** @var TextInput $component */
        $component = parent::getCurrentPasswordFormComponent();

        return $component
            ->belowContent('Needed to change your username or email.')
            ->visible(fn (Get $get) => $get('username') !== $this->getUser()->username
                || (string) $get('email') !== (string) $this->getUser()->email);
    }

    /** Filament calls this after saving the details. */
    protected function afterSave(): void
    {
        // Show what was stored: usernames and emails are saved in lowercase.
        $this->data['username'] = $this->getUser()->username;
        $this->data['email'] = $this->getUser()->email;
        $this->data['currentPassword'] = null;

        // The initials at the top come from the name.
        $this->dispatch('refresh-topbar');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Your details are saved';
    }

    // Password

    public function passwordForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('passwordData')
            ->components([
                $this->passwordField('currentPassword', 'Current password')
                    ->autocomplete('current-password')
                    ->currentPassword(guard: Filament::getAuthGuard()),
                $this->passwordField('password', 'New password')
                    ->autocomplete('new-password')
                    ->rule(Password::default()),
                $this->passwordField('passwordConfirmation', 'Confirm new password')
                    ->autocomplete('new-password')
                    ->same('password')
                    ->validationMessages(['same' => 'The two passwords are not the same.']),
            ]);
    }

    private function passwordField(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            // A value that isn't text stops here, before anything tries to hash it.
            ->rule('bail')
            ->string()
            ->password()
            ->revealable()
            ->required();
    }

    public function savePassword(): void
    {
        // Nobody gets to guess the current password over and over. This is the count Filament
        // keeps for the details too, so both sections share the same 5 tries a minute.
        $rateLimitKey = 'filament:auth:edit_profile:rate_limit:'.Filament::getUserScopedAuthIdentifier();

        if (RateLimiter::tooManyAttempts($rateLimitKey, maxAttempts: 5)) {
            $this->getRateLimitedNotification(new TooManyRequestsException(
                static::class,
                'savePassword',
                request()->ip(),
                RateLimiter::availableIn($rateLimitKey),
            ))?->send();

            return;
        }

        RateLimiter::hit($rateLimitKey);

        $user = $this->getUser();
        $user->update(['password' => $this->passwordForm->getState()['password']]);

        // Without this, the new password would log this browser out too.
        session()->put('password_hash_'.Filament::getAuthGuard(), $user->getAuthPassword());

        $this->passwordForm->fill();

        Notification::make()->success()->title('Your password is changed')->send();
    }

    // Colors

    public function colorsForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('colorsData')
            ->components([
                self::schemeField()->label('Your colors')->hiddenLabel(),
            ]);
    }

    /** The preview already shows the new colors, so the page doesn't have to load again. */
    public function saveColors(): void
    {
        $scheme = $this->colorsForm->getState()['color_scheme'];

        $user = $this->getUser();
        $user->color_scheme = $scheme === SiteSetting::current()->color_scheme ? null : $scheme;
        $user->save();

        Notification::make()->success()->title('Your colors are saved')->send();
    }

    private function changeSiteDefaultAction(): Action
    {
        return Action::make('changeSiteDefault')
            ->label('Change the site\'s default')
            ->color('gray')
            ->visible(fn () => auth()->user()->isAdministrator())
            ->requiresConfirmation()
            ->modalIconColor('warning')
            ->modalHeading('Change the colors for everyone?')
            ->modalDescription(fn () => self::siteDefaultWarning())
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

                Notification::make()->success()->title('The colors are changed for everyone')->send();

                // Closing the window ends its preview, so load the page to show the new colors.
                $this->redirect(self::getUrl());
            });
    }

    private static function siteDefaultWarning(): string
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
}
