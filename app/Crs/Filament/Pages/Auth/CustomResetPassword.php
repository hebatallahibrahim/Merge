<?php

namespace App\Crs\Filament\Pages\Auth;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class CustomResetPassword extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $layout = 'filament-panels::components.layout.base';

    protected string $view = 'crs.filament.pages.auth.reset-password';

    protected static bool $shouldRegisterNavigation = false;


    public ?string $token = null;

    public ?string $email = null;

    public ?array $data = [];

    // Screen toggle state
    public bool $passwordReset = false;

    public function mount(): void
    {
        if (auth()->check()) {
            $this->redirect(filament()->getUrl());

            return;
        }

        $this->token = request()->query('token');
        $this->email = request()->query('email');

        $this->form->fill([
            'email' => $this->email,
        ]);
    }

    public function form(Schema $Schema): Schema
    {
        return $Schema
            ->components([
                TextInput::make('password')
                    ->label('New Password')
                    ->placeholder('please enter your password')
                    ->prefixIcon('heroicon-m-lock-closed')
                    ->password()
                    ->revealable()
                    ->required()
                    ->rule(\Illuminate\Validation\Rules\Password::min(8)->letters()->numbers()) // BUG-016
                    ->same('passwordConfirmation'),

                TextInput::make('passwordConfirmation')
                    ->label('Re-enter new password')
                    ->placeholder('please re-enter your password')
                    ->prefixIcon('heroicon-m-lock-closed')
                    ->password()
                    ->revealable()
                    ->required(),
            ])
            ->statePath('data');
    }

    public function resetPassword(): void
    {
        $data = $this->form->getState();

        $credentials = [
            'token' => $this->token,
            'email' => $this->email,
            'password' => $data['password'],
            'password_confirmation' => $data['passwordConfirmation'],
        ];

        /** @var \Illuminate\Auth\Passwords\PasswordBroker $broker */
        $broker = Password::broker(filament()->getAuthPasswordBroker());

        // Pass a Closure delegating to updateUserPassword()
        $status = $broker->reset($credentials, function (mixed $user, string $password): void {
            $this->updateUserPassword($user, $password);
        });

        if ($status === Password::PASSWORD_RESET) {
            $this->passwordReset = true;
            return;
        }

        Notification::make()
            ->title(__($status))
            ->danger()
            ->send();
    }

    /**
     * Callback handler for Password::reset to prevent IDE parser stalls
     */
    public function updateUserPassword(mixed $user, string $password): void
    {
        if (method_exists($user, 'forceFill')) {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();
        }

        event(new PasswordReset($user));
    }


}
