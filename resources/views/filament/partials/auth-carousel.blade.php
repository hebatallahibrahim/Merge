<div x-data="{
    activeSlide: 0,
    slides: [{
            image: '{{ asset('images/slide1.jpg') }}',
            title: 'Every well, from donation to inauguration, in one place.',
            subtitle: 'Track country, partner, contract and engineering stages together'
        },
        {
            image: '{{ asset('images/slide2.jpg') }}',
            title: 'Turn your compassion into clean water.',
            subtitle: 'Bringing safe water to communities through efficient project delivery'
        },
        {
            image: '{{ asset('images/slide3.jpg') }}',
            title: 'Engineering gates, payments and reports, always up to date.',
            subtitle: 'Donors hear about progress as soon as it happens'
        }
    ],
    init() {
        setInterval(() => {
            this.activeSlide = (this.activeSlide + 1) % this.slides.length;
        }, 5000);
    }
}"
    class="relative hidden lg:flex flex-col justify-between p-12 lg:p-16 bg-slate-900 h-full overflow-hidden">
    <template x-for="(slide, index) in slides" :key="index">
        <div x-show="activeSlide === index" x-transition:enter="transition ease-out duration-700"
            x-transition:enter-start="opacity-0 scale-105" x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-500" x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0" class="absolute inset-0 bg-cover bg-center"
            :style="`background-image: url('${slide.image}');`">
            <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/40 to-black/20"></div>
        </div>
    </template>

    <div class="relative z-10">
        <img src="{{ asset('images/favicon5.png') }}" alt="Baitulmaal" class="h-28 w-auto object-contain">
    </div>

    <div class="relative z-10 text-white space-y-6 max-w-xl">
        <div class="flex items-center gap-2">
            <template x-for="(slide, index) in slides" :key="index">
                <button type="button" @click="activeSlide = index"
                    class="h-1.5 rounded-full transition-all duration-300"
                    :class="activeSlide === index ? 'w-10 bg-amber-400' : 'w-4 bg-white/40 hover:bg-white/70'"></button>
            </template>
        </div>

        <div>
            <h2 x-text="slides[activeSlide].title" class="text-3xl font-bold leading-tight drop-shadow-sm"></h2>
            <p x-text="slides[activeSlide].subtitle" class="text-base text-gray-300 mt-3 font-light"></p>
        </div>
    </div>
</div>
