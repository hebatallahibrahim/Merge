{{-- Beside the avatar: "Welcome Ahmed". --}}
@auth
    <span class="wms-user-greeting">Welcome {{ \Illuminate\Support\Str::before(trim((string) auth()->user()->name), ' ') ?: auth()->user()->name }}</span>
@endauth
