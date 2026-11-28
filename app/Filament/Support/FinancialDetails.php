<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Payment\Actions\ApproveProjectBudget;
use App\Domain\Project\Models\Project;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

/**
 * The project's financial details: approved budget, admin fee and the
 * donor's restriction. Finance sets them from the project page itself as
 * well as from the Payments tab (the client's Finance workflow, 28 November
 * 2026: "Project Details: view + limited edit, financial information only").
 * Approving the budget signs it with the user's name and the date.
 */
final class FinancialDetails
{
    /**
     * @param  Closure(): Project  $project
     * @param  Closure(): bool  $visible
     */
    public static function action(string $name, string $label, Closure $project, Closure $visible, ?Closure $after = null): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon('heroicon-o-banknotes')
            ->color('gray')
            ->visible($visible)
            ->modalHeading('Financial details')
            ->modalDescription('The approved budget is signed by you as Finance, with today\'s date.')
            ->fillForm(fn (): array => [
                'approved_budget' => $project()->approved_budget ?? $project()->contracted_amount,
                'admin_fee' => $project()->admin_fee,
                'donor_restriction' => $project()->donor_restriction,
            ])
            ->schema([
                TextInput::make('approved_budget')->label('Approved budget')->numeric()->prefix('$')->minValue(0.01)->required(),
                TextInput::make('admin_fee')->label('Admin fee kept from the gift')->numeric()->prefix('$')->minValue(0),
                Textarea::make('donor_restriction')
                    ->label('Donor restriction')
                    ->helperText('Anything the donor limited the gift to.')
                    ->rows(2),
            ])
            ->action(function (array $data) use ($project, $after): void {
                if (DomainStep::attempt(fn () => app(ApproveProjectBudget::class)->handle(
                    $project(),
                    auth()->user(),
                    (float) $data['approved_budget'],
                    filled($data['admin_fee'] ?? null) ? (float) $data['admin_fee'] : null,
                    $data['donor_restriction'] ?? null,
                ))) {
                    Notification::make()->success()->title('Financial details saved')->send();

                    if ($after) {
                        $after();
                    }
                }
            });
    }
}
