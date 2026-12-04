<?php

namespace App\Crs\Filament\Support\Actions;

use App\Crs\Models\User;
use App\Crs\Services\Users\UserAvatar;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Alignment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

final class ChangeProfilePhotoAction
{
    public static function make(): Action
    {
        return FormModalActions::forEdit(Action::make('changeProfilePhoto'))
            ->label('Change profile photo')
            ->icon('heroicon-o-camera')
            ->sort(1)
            ->modalHeading('Change profile photo')
            ->modalDescription('Choose a photo and adjust how it appears in your avatar.')
            ->modalIcon('heroicon-o-camera')
            ->modalIconColor('primary')
            ->modalAlignment(Alignment::Center)
            ->modalWidth('sm')
            ->extraModalWindowAttributes(['class' => 'profile-photo-modal'])
            ->extraModalOverlayAttributes(['class' => 'profile-photo-overlay'])
            ->fillForm(function (): array {
                $user = self::account();

                return ['photo' => $user->getAvatarVersion() === null ? null : $user->avatar_path];
            })
            ->schema([
                FileUpload::make('photo')
                    ->label('Profile photo')
                    ->hiddenLabel()
                    ->avatar()
                    ->alignCenter()
                    ->placeholder('<span class="filepond--label-action">Choose photo</span>')
                    ->imageAspectRatio('1:1')
                    ->imageEditor()
                    ->imageEditorAspectRatioOptions(['1:1'])
                    ->automaticallyOpenImageEditorForAspectRatio()
                    ->automaticallyCropImagesToAspectRatio(false)
                    ->automaticallyResizeImagesToHeight(null)
                    ->automaticallyResizeImagesToWidth(null)
                    ->acceptedFileTypes(UserAvatar::MIME_TYPES)
                    ->maxSize(fn (): int => UserAvatar::uploadLimitKilobytes())
                    ->disk('local')
                    ->visibility('private')
                    ->storeFiles(false)
                    ->getUploadedFileUsing(function (string $file): ?array {
                        $user = self::account();
                        $url = $file === $user->avatar_path ? $user->getAvatarPreviewUrl() : null;

                        return $url === null ? null : [
                            'name' => 'Profile photo.webp',
                            'size' => 0,
                            'type' => 'image/webp',
                            'url' => $url,
                        ];
                    })
                    ->helperText(fn (): string => 'JPEG, PNG, or WebP · Up to '
                        . Number::fileSize(UserAvatar::uploadLimitKilobytes() * 1024, precision: 1)
                        . '. Use the pencil to crop or × to remove, then select Save.'),
            ])
            ->action(function (Action $action, array $data, UserAvatar $avatars, Component $livewire): void {
                $user = self::account();
                $photo = $data['photo'] ?? null;

                try {
                    if ($photo instanceof UploadedFile) {
                        $avatars->replace($user, $photo);
                    } elseif ($photo === null && $user->avatar_path !== null) {
                        $avatars->remove($user);
                    } elseif ($photo === $user->avatar_path) {
                        return;
                    } else {
                        throw ValidationException::withMessages(['photo' => 'Choose a new photo and try again.']);
                    }
                } catch (ValidationException $exception) {
                    $index = $action->getNestingIndex() ?? 0;
                    throw ValidationException::withMessages([
                        "mountedActions.{$index}.data.photo" => $exception->errors()['photo'],
                    ]);
                }

                $livewire->dispatch(
                    'profile-avatar-updated',
                    userId: (int) $user->getKey(),
                    url: $user->getFilamentAvatarUrl(),
                    previewUrl: $user->getAvatarPreviewUrl(),
                );
                $livewire->dispatch('refresh-topbar');

                Notification::make()->title($photo === null ? 'Profile photo removed' : 'Profile photo updated')->success()->send();
            });
    }

    private static function account(): User
    {
        $user = filament()->auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
