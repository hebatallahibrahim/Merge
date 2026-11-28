@php
    $maxAttachmentBytes = (int) config('program-discussion.max_attachment_kilobytes') * 1024;
    $phpFileLimit = ini_parse_quantity((string) ini_get('upload_max_filesize'));
    $phpPostLimit = ini_parse_quantity((string) ini_get('post_max_size'));
    $requestBudget = $phpPostLimit > 0 ? max(1, $phpPostLimit - 16_384) : null;
    $maxAttachmentBytes = min(array_filter(
        [$maxAttachmentBytes, $phpFileLimit, $requestBudget],
        fn ($limit): bool => $limit > 0,
    ));
    $attachmentLimit = \Illuminate\Support\Number::fileSize($maxAttachmentBytes);
    $attachmentErrors = collect($errors->get($uploadsModel))
        ->merge(collect($errors->get($uploadsModel . '.*'))->flatten())
        ->unique();
@endphp

<div class="pd-composer"
    x-data="{ uploading: false, progress: 0, uploadError: '' }"
    x-on:change.capture="
        if ($event.target.type === 'file') {
            uploadError = ''
            const files = Array.from($event.target.files)
            const oversized = files.find(file => file.size > {{ $maxAttachmentBytes }})
            if (oversized) {
                uploadError = oversized.name + @js(" exceeds the {$attachmentLimit} limit. Choose a smaller file.")
            } else if (@js($requestBudget !== null) && files.reduce((total, file) => total + file.size, 0) > @js($requestBudget)) {
                uploadError = 'These files exceed the server limit for one upload. Try attaching them in smaller batches.'
            }
            if (uploadError) {
                $event.target.value = ''
                $event.stopImmediatePropagation()
            }
        }
    "
    x-on:livewire-upload-start="uploading = true; progress = 0"
    x-on:livewire-upload-progress="progress = $event.detail.progress"
    x-on:livewire-upload-finish="uploading = false"
    x-on:livewire-upload-cancel="uploading = false"
    x-on:livewire-upload-error="uploading = false; uploadError = 'Upload failed. Check the file type and size, then try attaching it again.'"
    x-on:keydown.enter.capture="if (uploading && $event.target.tagName === 'TEXTAREA' && !$event.shiftKey) { $event.preventDefault(); $event.stopPropagation() }"
>
    {{-- Textarea --}}
    <x-crs.mention-field :model="$bodyModel" :placeholder="$placeholder" :submit="$submitMethod" :autofocus="$bodyModel !== 'body'" />
    @error($bodyModel)
        <p role="alert" class="mt-2 text-xs font-medium text-red-700 dark:text-red-300">{{ $message }}</p>
    @enderror

    {{-- Mention autocomplete dropdown --}}
    @if (count($mentionResults) > 0 && $mentionTarget === $bodyModel)
        <div data-mention-list="{{ $bodyModel }}"
            class="pd-mention-list relative z-30 mt-1 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-lg
                    dark:border-white/10 dark:bg-gray-800">
            <p
                class="border-b border-gray-100 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-gray-400 dark:border-white/10 dark:text-gray-500">
                Mention a user
            </p>
            @foreach ($mentionResults as $user)
                <button tabindex="-1" type="button" @mousedown.prevent
                    wire:click="selectMention({{ $user['id'] }}, '{{ addslashes($user['name']) }}')"
                    class="flex w-full items-center gap-2.5 px-3 py-2 text-left transition
                           pd-mention-option">
                    <div
                        class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary-100 text-xs font-semibold text-primary-700 dark:bg-primary-900/40 dark:text-primary-300">
                        @if ($user['id'] === 0)
                            <x-filament::icon icon="heroicon-m-user-group" class="h-3.5 w-3.5" />
                        @else
                            {{ strtoupper(substr($user['name'], 0, 1)) }}
                        @endif
                    </div>
                    <div class="min-w-0">
                        <div class="truncate text-sm font-medium text-gray-900 dark:text-white">{{ $user['name'] }}
                        </div>
                        <div class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $user['email'] }}</div>
                    </div>
                </button>
            @endforeach
        </div>
    @endif

    {{-- File upload previews --}}
    @if (!empty($uploads))
        <div class="mt-2 flex flex-wrap gap-2">
            @foreach ($uploads as $index => $file)
                @php
                    $fileName = is_string($file) ? basename($file) : 'Attachment';
                    $displaySize = null;

                    if ($file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile) {
                        try {
                            $displaySize = \Illuminate\Support\Number::fileSize($file->getSize(), precision: 1);
                            $fileName = $file->getClientOriginalName() ?: 'Attachment';
                        } catch (\League\Flysystem\FilesystemException) {
                            // A failed or expired temporary upload must not break the composer.
                        }
                    }
                @endphp
                <div
                    class="flex max-w-full flex-wrap items-center gap-1.5 rounded-lg border border-gray-200 bg-gray-50 px-2 py-1 text-xs
                            dark:border-white/10 dark:bg-white/5">
                    <x-filament::icon icon="heroicon-o-paper-clip" class="h-3.5 w-3.5 shrink-0 text-gray-400" />
                    <span class="max-w-[140px] truncate font-medium text-gray-700 dark:text-gray-300"
                        title="{{ $fileName }}">
                        {{ $fileName }}
                    </span>
                    @if ($displaySize === null)
                        <span role="alert" class="text-red-700 dark:text-red-300">Upload unavailable. Remove and attach again.</span>
                    @else
                        <span class="text-gray-400 dark:text-gray-500">{{ $displaySize }}</span>
                    @endif
                    <button type="button" wire:click="{{ $removeMethod }}({{ $index }})"
                        class="ml-0.5 rounded p-0.5 text-gray-400 transition hover:bg-red-50 hover:text-red-500 dark:hover:bg-red-900/20 dark:hover:text-red-400"
                        title="Remove file">
                        <x-filament::icon icon="heroicon-m-x-mark" class="h-3 w-3" />
                    </button>
                </div>
            @endforeach
        </div>
    @endif

    <p x-cloak x-show="uploadError" x-text="uploadError" role="alert"
        class="mt-2 break-words text-xs font-medium text-red-700 dark:text-red-300"></p>
    @foreach ($attachmentErrors as $message)
        <p role="alert" class="mt-2 text-xs font-medium text-red-700 dark:text-red-300">{{ $message }}</p>
    @endforeach

    {{-- Toolbar: attach + submit --}}
    <div class="mt-1.5 flex flex-wrap items-center justify-between gap-2">
        {{-- Hidden real file input --}}
        <input type="file" wire:model="{{ $uploadsModel }}" x-ref="fileInput" class="hidden"
            accept="{{ implode(',', config('program-discussion.allowed_mimes')) }}"
            multiple />
        <button type="button" x-on:click="$refs.fileInput.click()" x-bind:disabled="uploading"
            class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-medium text-gray-500 transition
                   hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-gray-200"
            title="Attach files">
            <x-filament::icon icon="heroicon-o-paper-clip" class="h-4 w-4" />
            <span>Attach</span>
            <span x-cloak x-show="!uploading" class="text-gray-500 dark:text-gray-400">· {{ $attachmentLimit }} per file</span>
            {{-- Upload loading state --}}
            <span wire:loading wire:target="{{ $uploadsModel }}" class="text-primary-500">
                <x-filament::loading-indicator class="h-3.5 w-3.5" />
            </span>
            <span x-cloak x-show="uploading" x-text="progress + '%'" aria-live="polite"></span>
        </button>

        <div class="ml-auto flex items-center gap-2">
            @isset($cancelMethod)
                <button type="button" wire:click="{{ $cancelMethod }}"
                    x-on:click="if (uploading) $wire.$cancelUpload(@js($uploadsModel))"
                    wire:loading.attr="disabled" wire:target="{{ $submitMethod }}"
                    class="fi-btn fi-size-sm fi-btn-color-gray fi-btn-outline rounded-lg px-2.5 py-1.5 text-xs font-medium">
                    Cancel
                </button>
            @endisset
            <button type="button" wire:click="{{ $submitMethod }}" wire:loading.attr="disabled" x-bind:disabled="uploading"
                wire:loading.class="opacity-60 cursor-not-allowed"
                class="inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition
                       hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500/50
                       disabled:opacity-60">
                <span wire:loading.remove wire:target="{{ $submitMethod }}">
                    <x-filament::icon :icon="$submitIcon ?? 'heroicon-m-paper-airplane'" class="h-3.5 w-3.5" />
                </span>
                <span wire:loading wire:target="{{ $submitMethod }}">
                    <x-filament::loading-indicator class="h-3.5 w-3.5" />
                </span>
                <span wire:loading.remove wire:target="{{ $submitMethod }}">{{ $submitLabel ?? 'Send' }}</span>
                <span wire:loading wire:target="{{ $submitMethod }}">{{ $submittingLabel ?? 'Sending…' }}</span>
            </button>
        </div>
    </div>
</div>
