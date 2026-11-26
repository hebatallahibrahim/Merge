<div class="min-h-screen h-screen w-full bg-white dark:bg-gray-900 grid grid-cols-1 lg:grid-cols-2 overflow-hidden">

    {{-- LEFT SIDE: Shared Carousel Partial --}}
    @include('crs.filament.partials.auth-carousel')

    {{-- RIGHT SIDE: Full-Height Login Form --}}
    <div class="flex flex-col justify-between p-8 sm:p-12 lg:p-16 bg-white dark:bg-gray-900 h-full overflow-y-auto">

        {{-- Language Switcher --}}
        <div class="flex justify-end">
            <button type="button"
                class="inline-flex items-center gap-2 px-3.5 py-2 border border-gray-200 dark:border-gray-700 rounded-lg text-xs font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800 transition">
                <x-heroicon-m-language class="w-4 h-4 text-gray-500" />
                <span>English</span>
                <x-heroicon-m-chevron-down class="w-3 h-3 text-gray-400" />
            </button>
        </div>

        {{-- Form Area --}}
        <div class="w-full max-w-md mx-auto my-auto py-8">
            <div class="mb-8">
                <h1 class="text-3xl font-bold text-gray-900 dark:text-white">Login</h1>
                <p class="text-sm text-gray-400 mt-2">Please Fill in your login form to continue</p>
            </div>

            <form wire:submit="authenticate" class="space-y-6">
                {{ $this->form }}

                {{-- Side-by-Side: Remember Me (Left) & Forget Password (Right) --}}
                <div class="flex items-center justify-between text-xs sm:text-sm">
                    <label class="flex items-center gap-2 cursor-pointer select-none text-gray-600 dark:text-gray-400">
                        <input type="checkbox" wire:model="data.remember"
                            class="h-4 w-4 rounded border-gray-300 dark:border-gray-700 text-amber-500 focus:ring-amber-400 dark:bg-gray-800">
                        <span class="text-xs font-medium">Remember me</span>
                    </label>

                    @if (filament()->hasPasswordReset())
                        <a href="{{ filament()->getRequestPasswordResetUrl() }}"
                            class="text-xs font-medium text-gray-600 dark:text-gray-400 hover:text-amber-600 dark:hover:text-amber-400 underline underline-offset-4 transition">
                            Forget Password ?
                        </a>
                    @endif
                </div>

                {{-- Gold Action Button --}}
                <button type="submit"
                    class="w-full py-3 px-4 bg-amber-400 hover:bg-amber-500 active:bg-amber-600 text-gray-950 font-semibold rounded-xl shadow-xs transition duration-150 focus:outline-none focus:ring-2 focus:ring-amber-400/50">
                    Login
                </button>
            </form>
        </div>

        <div class="hidden sm:block"></div>
    </div>

</div>
