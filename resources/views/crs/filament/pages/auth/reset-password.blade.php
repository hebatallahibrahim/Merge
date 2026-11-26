<div class="min-h-screen h-screen w-full bg-white dark:bg-gray-900 grid grid-cols-1 lg:grid-cols-2 overflow-hidden">

    {{-- LEFT SIDE: Shared Carousel Partial --}}
    @include('crs.filament.partials.auth-carousel')

    {{-- RIGHT SIDE --}}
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

        {{-- STEP 1: Create New Password Form --}}
        @if (!$passwordReset)
            <div class="w-full max-w-md mx-auto my-auto py-8">
                <div class="mb-8">
                    <div class="flex items-center gap-3">
                        <a href="{{ filament()->getLoginUrl() }}"
                            class="text-gray-700 dark:text-gray-300 hover:text-amber-500 transition">
                            <x-heroicon-m-arrow-left class="w-6 h-6" />
                        </a>
                        <h1 class="text-3xl font-bold text-gray-900 dark:text-white">Create a new password</h1>
                    </div>
                    <p class="text-xs text-gray-400 mt-2 leading-relaxed">
                        Enter your new password below to complete the reset process . ensure it's strong and secure
                    </p>
                </div>

                <form wire:submit="resetPassword" class="space-y-6">
                    {{ $this->form }}

                    <button type="submit"
                        class="w-full py-3 px-4 bg-amber-400 hover:bg-amber-500 active:bg-amber-600 text-gray-950 font-semibold rounded-xl shadow-xs transition duration-150 focus:outline-none focus:ring-2 focus:ring-amber-400/50">
                        Submit
                    </button>
                </form>
            </div>

            {{-- STEP 2: Password Created Confirmation Screen --}}
        @else
            <div class="w-full max-w-md mx-auto my-auto py-8 text-center">
                <div class="flex items-center gap-3 justify-start mb-2">
                    <a href="{{ filament()->getLoginUrl() }}"
                        class="text-gray-700 dark:text-gray-300 hover:text-amber-500 transition">
                        <x-heroicon-m-arrow-left class="w-6 h-6" />
                    </a>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Password Created</h1>
                </div>
                <p class="text-xs text-gray-400 text-left pl-9 mb-6">please remember it for Later use</p>

                {{-- Green Checkmark Badge --}}
                <div class="my-8 flex justify-center">
                    <div
                        class="w-20 h-20 rounded-full bg-emerald-50 dark:bg-emerald-950/40 flex items-center justify-center border border-emerald-100 dark:border-emerald-900/50">
                        <x-heroicon-s-check-circle class="w-12 h-12 text-emerald-500" />
                    </div>
                </div>

                <h2 class="text-lg font-bold text-gray-900 dark:text-white">Your password has been successfully reset !
                </h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-2">
                    you can now login with your new password
                </p>

                {{-- Back to Login Button --}}
                <div class="mt-8">
                    <a href="{{ filament()->getLoginUrl() }}"
                        class="inline-flex justify-center items-center w-full py-3 px-4 bg-amber-400 hover:bg-amber-500 active:bg-amber-600 text-gray-950 font-semibold rounded-xl shadow-xs transition duration-150">
                        Back to login
                    </a>
                </div>
            </div>
        @endif

        <div class="hidden sm:block"></div>
    </div>

</div>
