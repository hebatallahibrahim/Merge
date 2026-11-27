<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use App\Models\User;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Split-screen sign-in shared with the CRS: image carousel on the left,
 * form on the right. Only the presentation changes; authentication,
 * throttling and the remember-me flag are Filament's own.
 */
class Login extends BaseLogin
{
    protected static string $layout = 'filament-panels::components.layout.base';

    protected string $view = 'filament.pages.auth.login';

    /**
     * This is the one sign-in for both modules, so anyone with a role in
     * either may sign in here; the launcher then opens their module.
     */
    protected function isUserAllowedToAccessPanel(Authenticatable $user): bool
    {
        return $user instanceof User ? $user->modules() !== [] : parent::isUserAllowedToAccessPanel($user);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
        ]);
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Email')
            ->email()
            ->placeholder('please enter your email')
            ->prefixIcon('heroicon-m-user')
            ->required()
            ->autocomplete()
            ->autofocus();
    }

    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label('Password')
            ->placeholder('please enter your password')
            ->prefixIcon('heroicon-m-lock-closed')
            ->password()
            ->revealable()
            ->required();
    }
}
