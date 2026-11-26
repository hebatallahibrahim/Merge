<x-crs.window :id="$windowId" :title="$record?->title ?? 'Program Details'" :width="820" :height="640" :index="$index" :total="$total">
    {{-- ── Tab bar ──────────────────────────────────────────────────────────── --}}
    <div class="rw-tabs" @if ($detailsLoaded) wire:poll.visible.15s="refreshCommentCount" @endif>
        <button type="button" wire:click="switchToOverview" @disabled(!$detailsLoaded)
            class="rw-tab {{ $activeTab === 'overview' ? 'rw-tab--active' : '' }}">
            <x-filament::icon icon="heroicon-o-document-text" class="h-4 w-4 shrink-0" />
            Overview
        </button>
        <button type="button" wire:click="switchToDiscussion" @disabled(!$detailsLoaded)
            class="rw-tab {{ $activeTab === 'discussion' ? 'rw-tab--active' : '' }}">
            <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="h-4 w-4 shrink-0" />
            Discussion
            @include('crs.livewire.partials.program-comment-count', ['count' => $commentCount])
        </button>
    </div>

    {{-- ── Tab content ─────────────────────────────────────────────────────── --}}
    <div class="rw-tab-content" @unless ($detailsLoaded) wire:init="loadDetails" @endunless>
        @if (!$detailsLoaded)
            <div class="rw-tab-loading flex items-center gap-2 p-4 text-sm text-gray-500 dark:text-gray-400" role="status">
                <x-filament::loading-indicator class="size-4" />
                {{ $activeTab === 'discussion' ? 'Loading discussion…' : 'Loading program…' }}
            </div>
        @elseif ($activeTab === 'overview')
            {{ $this->projectInfolist }}
        @else
            @livewire(
                \App\Crs\Livewire\ProgramDiscussionPanel::class,
                [
                    'programId' => $programId,
                    'focusCommentId' => $focusCommentId,
                ],
                key('discussion-' . $windowId)
            )
        @endif
    </div>
</x-crs.window>
