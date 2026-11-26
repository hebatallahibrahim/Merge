<?php

namespace App\Crs\Filament\Pages\Auth;


use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;

class CustomLogin extends BaseLogin
{
    protected static string $layout = 'filament-panels::components.layout.base';
    protected string $view = 'crs.filament.pages.auth.custom-login';
    public function form(Schema $Schema): Schema
    {
        return $Schema
            ->components([
                $this->getLoginFormComponent(),
                $this->getPasswordFormComponent(),
            ])
            ->statePath('data');
    }

    protected function getLoginFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Email')
            ->email() // <--- Ensures valid email format
            ->placeholder('please enter your username')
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

    public function authenticate(): ?LoginResponse
    {
        return parent::authenticate();
    }
}
