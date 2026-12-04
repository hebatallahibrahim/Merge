<div class="min-h-screen h-screen w-full bg-white grid grid-cols-1 lg:grid-cols-2 overflow-hidden">

    @include('filament.partials.auth-carousel')

    <div class="flex flex-col justify-center p-8 sm:p-12 lg:p-16 bg-white h-full overflow-y-auto">
        <div class="w-full max-w-md mx-auto py-8">
            <div class="mb-8">
                <h1 class="text-3xl font-bold text-gray-900">Login</h1>
                <p class="text-sm text-gray-400 mt-2">Please fill in your login form to continue</p>
                @if (session('status'))
                    <p class="text-sm text-amber-700 bg-amber-50 rounded-lg px-3 py-2 mt-4" role="status">{{ session('status') }}</p>
                @endif
            </div>

            <form wire:submit="authenticate" class="space-y-6">
                {{ $this->form }}

                <div class="flex items-center justify-between text-xs sm:text-sm">
                    <label class="flex items-center gap-2 cursor-pointer select-none text-gray-600">
                        <input type="checkbox" wire:model="data.remember"
                            class="h-4 w-4 rounded border-gray-300 text-amber-500 focus:ring-amber-400">
                        <span class="text-xs font-medium">Remember Me</span>
                    </label>

                    @if (filament()->hasPasswordReset())
                        <a href="{{ filament()->getRequestPasswordResetUrl() }}"
                            class="text-xs font-medium text-gray-600 hover:text-amber-600 underline underline-offset-4 transition">
                            Forgot password?
                        </a>
                    @endif
                </div>

                <button type="submit" wire:loading.attr="disabled"
                    class="w-full py-3 px-4 bg-amber-400 hover:bg-amber-500 active:bg-amber-600 disabled:opacity-70 text-gray-950 font-semibold rounded-xl shadow-xs transition duration-150 focus:outline-none focus:ring-2 focus:ring-amber-400/50">
                    Login
                </button>
            </form>
        </div>
    </div>

</div>
