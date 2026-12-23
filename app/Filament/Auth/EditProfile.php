<?php

namespace App\Filament\Auth;

use App\Filament\Resources\Users\Schemas\UserForm;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/** Filament's profile page, with a username and an optional email address. */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getNameFormComponent(),
                UserForm::username()
                    ->autocomplete('username')
                    ->live(debounce: 500),
                $this->getEmailFormComponent(),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]);
    }

    protected function getEmailFormComponent(): Component
    {
        return UserForm::email()->live(debounce: 500);
    }

    /** Changing anything used to log in asks for the current password. */
    protected function getCurrentPasswordFormComponent(): Component
    {
        /** @var TextInput $component */
        $component = parent::getCurrentPasswordFormComponent();

        return $component->visible(fn (Get $get) => filled($get('password'))
            || $get('username') !== $this->getUser()->username
            || (string) $get('email') !== (string) $this->getUser()->email);
    }
}
