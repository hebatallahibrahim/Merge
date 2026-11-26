<div wire:partial="open-window-cards">
    @foreach ($openProgramWindows as $window)
        @livewire(
            \App\Crs\Livewire\ProgramWindowCard::class,
            [
                'programId' => $window['programId'],
                'windowId' => $window['id'],
                'index' => $loop->index,
                'total' => count($openProgramWindows),
                'initialTab' => $window['initialTab'] ?? 'overview',
                'focusCommentId' => $window['focusCommentId'] ?? null,
            ],
            key($window['id'])
        )
    @endforeach
</div>
