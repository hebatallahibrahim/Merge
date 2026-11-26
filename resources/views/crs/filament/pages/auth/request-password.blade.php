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

        {{-- STEP 1: Enter Mail Form --}}
        @if (!$emailSent)
            <div class="w-full max-w-md mx-auto my-auto py-8">
                <div class="mb-8">
                    <div class="flex items-center gap-3">
                        <a href="{{ filament()->getLoginUrl() }}"
                            class="text-gray-700 dark:text-gray-300 hover:text-amber-500 transition">
                            <x-heroicon-m-arrow-left class="w-6 h-6" />
                        </a>
                        <h1 class="text-3xl font-bold text-gray-900 dark:text-white">Forget Password</h1>
                    </div>
                    <p class="text-sm text-gray-400 mt-2">Please enter your mail</p>
                </div>

                <form wire:submit="request" class="space-y-6">
                    {{ $this->form }}

                    <button type="submit"
                        class="w-full py-3 px-4 bg-amber-400 hover:bg-amber-500 active:bg-amber-600 text-gray-950 font-semibold rounded-xl shadow-xs transition duration-150 focus:outline-none focus:ring-2 focus:ring-amber-400/50">
                        Submit
                    </button>
                </form>
            </div>

            {{-- STEP 2: Email Confirmation Screen --}}
        @else
            <div class="w-full max-w-md mx-auto my-auto py-8 text-center">
                <div class="flex items-center gap-3 justify-start mb-6">
                    <button type="button" wire:click="$set('emailSent', false)"
                        class="text-gray-700 dark:text-gray-300 hover:text-amber-500 transition">
                        <x-heroicon-m-arrow-left class="w-6 h-6" />
                    </button>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Email Confirmation</h1>
                </div>

                {{-- Envelope Icon Illustration --}}
                <div class="my-8 flex justify-center">
                    <div
                        class="w-20 h-20 rounded-2xl bg-amber-50 dark:bg-amber-950/40 flex items-center justify-center border border-amber-100 dark:border-amber-900/50">
                        <x-heroicon-o-envelope-open class="w-10 h-10 text-amber-500" />
                    </div>
                </div>

                <h2 class="text-xl font-bold text-gray-900 dark:text-white">Please check your mail</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-2 max-w-xs mx-auto">
                    we sent a password reset link to your email, please check your inbox
                </p>

                {{-- Action Button --}}
                <div class="mt-8 space-y-4">
                    <a href="https://mail.google.com" target="_blank"
                        class="inline-flex justify-center items-center w-full py-3 px-4 bg-amber-400 hover:bg-amber-500 active:bg-amber-600 text-gray-950 font-semibold rounded-xl shadow-xs transition duration-150">
                        Open Gmail
                    </a>

                    <div class="text-xs text-gray-500 dark:text-gray-400 pt-2">
                        Didn't receive the email ?
                        <button type="button" wire:click="resend"
                            class="font-semibold text-gray-900 dark:text-white hover:text-amber-500 underline underline-offset-4 ml-1">
                            Resend
                        </button>
                    </div>
                </div>
            </div>
        @endif

        <div class="hidden sm:block"></div>
    </div>

</div>
