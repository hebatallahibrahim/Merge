<?php

namespace App\Crs\Filament\Pages\Auth;

use Filament\Auth\Notifications\ResetPassword;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Notifications\Auth\ResetPassword as ResetPasswordNotification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Facades\Password;

class CustomRequestPassword extends Page implements HasForms
{
    use InteractsWithForms;
    use \DanHarrin\LivewireRateLimiting\WithRateLimiting; // restores Filament's throttling (BUG-016)

    protected static string $layout = 'filament-panels::components.layout.base';

    protected string $view = 'crs.filament.pages.auth.request-password';

    protected static bool $shouldRegisterNavigation = false;

    public ?array $data = [];

    // State flags for screen switching
    public bool $emailSent = false;
    public string $submittedEmail = '';

    public function mount(): void
    {
        if (auth()->check()) {
            $this->redirect(filament()->getUrl());

            return;
        }

        $this->form->fill();
    }

    public function form(Schema $Schema): Schema
    {
        return $Schema
            ->components([
                TextInput::make('email')
                    ->label('Email')
                    ->placeholder('please enter your email address')
                    ->prefixIcon('heroicon-m-envelope')
                    ->email()
                    ->required()
                    ->autofocus(),
            ])
            ->statePath('data');
    }

    public function request(): void
    {
        if (! $this->throttled()) {
            return;
        }

        $data = $this->form->getState();
        $this->submittedEmail = $data['email'];

        $this->sendLink($this->submittedEmail);

        // Always show the same confirmation screen, whether or not the email is
        // registered, so the form cannot be used to discover accounts (BUG-016).
        $this->emailSent = true;
    }

    public function resend(): void
    {
        if (empty($this->submittedEmail) || ! $this->throttled()) {
            return;
        }

        $this->sendLink($this->submittedEmail);

        Notification::make()
            ->title('If an account exists for this email, a new reset link has been sent.')
            ->success()
            ->send();
    }

    protected function sendLink(string $email): void
    {
        Password::broker(filament()->getAuthPasswordBroker())->sendResetLink(
            ['email' => $email],
            function (CanResetPassword $user, string $token): void {
                $notification = new ResetPassword($token);
                $notification->url = filament()->getResetPasswordUrl($token, $user);

                $user->notify($notification);
            }
        );
    }

    /** Max 3 requests per minute per visitor. */
    protected function throttled(): bool
    {
        try {
            $this->rateLimit(3);

            return true;
        } catch (\DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException $e) {
            Notification::make()
                ->title("Too many requests. Please try again in {$e->secondsUntilAvailable} seconds.")
                ->danger()
                ->send();

            return false;
        }
    }
}
