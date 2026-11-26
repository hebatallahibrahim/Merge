@props(['user' => null, 'background' => null, 'loading' => 'lazy', 'previewable' => false])

@php
    use Illuminate\Support\Str;

    $userId = (int) ($user?->getKey() ?? 0);
    $name = $user?->name ?? 'Unknown user';
    $url = $user?->getFilamentAvatarUrl();
    $initials = collect(explode(' ', Str::squish($user?->name ?? '')))
        ->filter()
        ->take(2)
        ->map(fn (string $name): string => Str::upper(Str::substr($name, 0, 1)))
        ->join('');
    $colours = [
        'bg-blue-600', 'bg-indigo-600', 'bg-violet-600', 'bg-purple-600',
        'bg-pink-600', 'bg-rose-600', 'bg-orange-700', 'bg-amber-700',
        'bg-teal-700', 'bg-cyan-700', 'bg-emerald-700', 'bg-lime-700',
    ];
@endphp

<span
    x-data
    data-preview-url="{{ $user?->getAvatarPreviewUrl() }}"
    x-on:profile-avatar-updated.window="
        if (Number($event.detail.userId) === {{ $userId }}) {
            const photo = $refs.photo;
            const url = $event.detail.url;
            $el.dataset.previewUrl = $event.detail.previewUrl ?? '';
            if (photo.getAttribute('src') !== url) {
                if (url) {
                    photo.src = url;
                } else {
                    photo.removeAttribute('src');
                }
            }
        }
    "
    @unless ($previewable) aria-hidden="true" @endunless
    {{ $attributes->class([
        'user-avatar relative inline-grid size-8 shrink-0 place-items-center rounded-full align-middle text-xs font-semibold text-white',
        $background ?? $colours[$userId % count($colours)],
    ]) }}
>
    <img x-ref="photo"
        x-init="if ($el.hasAttribute('src') && $el.complete && !$el.naturalWidth) $el.removeAttribute('src')"
        x-on:error="$el.removeAttribute('src')"
        @if ($url) src="{{ $url }}" @endif
        loading="{{ $loading }}" decoding="async" alt=""
        class="user-avatar__photo absolute inset-0 size-full rounded-full object-cover">
    <span class="user-avatar__initials" aria-hidden="true">{{ $initials ?: '?' }}</span>

    @if ($previewable)
        <button type="button" class="user-avatar__preview absolute inset-0 rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600"
            aria-label="View profile photo for {{ $name }}"
            aria-haspopup="dialog"
            x-on:click.stop="$dispatch('open-profile-avatar', { name: @js($name), url: $root.dataset.previewUrl })">
        </button>
    @endif
</span>
