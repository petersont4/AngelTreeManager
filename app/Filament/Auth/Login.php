<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Support\Str;
use SensitiveParameter;

class Login extends BaseLogin
{
    /** Emails are stored in lowercase, so look them up the same way. */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return [
            ...parent::getCredentialsFromFormData($data),
            'email' => Str::lower($data['email']),
        ];
    }
}
