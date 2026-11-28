@props(['model', 'rows' => 2, 'placeholder' => '', 'submit' => null, 'autofocus' => false])

<div class="pd-mention-field" x-data="{
    model: @js($model),
    submit: @js($submit),
    autofocus: @js((bool) $autofocus),
    text: '',
    timer: null,
    active: 0,
    h: null,

    get open() {
        return this.$wire.mentionTarget === this.model && (this.$wire.mentionResults || []).length > 0;
    },

    items() {
        const box = this.$root.closest('.pd-composer') || this.$root.parentElement;
        return box.querySelectorAll('[data-mention-list=' + this.model + '] .pd-mention-option');
    },

    paint() {
        this.items().forEach((b, i) => {
            b.classList.toggle('is-active', i === this.active);
            if (i !== this.active) return;
            if (!b.closest('.rw-frame.is-mobile')) {
                b.scrollIntoView({ block: 'nearest' });
                return;
            }
            const list = b.closest('[data-mention-list]');
            const optionBounds = b.getBoundingClientRect();
            const listBounds = list.getBoundingClientRect();
            if (optionBounds.top < listBounds.top) list.scrollTop += optionBounds.top - listBounds.top;
            else if (optionBounds.bottom > listBounds.bottom) list.scrollTop += optionBounds.bottom - listBounds.bottom;
        });
    },
    autosize() {
        const ta = this.$refs.ta;
        if (!ta) return;
        ta.style.height = 'auto';
        this.h = Math.min(ta.scrollHeight, 120);
        ta.style.height = '';
    },

    init() {
        this.text = this.$wire[this.model] ?? '';

        this.$watch(() => this.$wire[this.model], (v) => {
            this.text = v ?? '';
            this.$nextTick(() => this.autosize());
        });

        this.$watch(() => JSON.stringify(this.$wire.mentionResults || []), () => {
            this.active = 0;
            this.$nextTick(() => this.paint());
        });

        this.$nextTick(() => this.autosize());

        if (this.autofocus) {
            this.$nextTick(() => setTimeout(() => {
                const ta = this.$refs.ta;
                if (!ta) return;
                ta.focus({ preventScroll: !!ta.closest('.rw-frame.is-mobile') });
                ta.setSelectionRange(ta.value.length, ta.value.length);
            }, 50));
        }
    },

    get used() {
        return Object.values(this.$wire.mentionMap || {}).filter((n) => n && this.text.includes('@' + n));
    },

    onInput(e) {
        const ta = e.target;
        this.text = ta.value;
        this.autosize();
        const m = ta.value.slice(0, ta.selectionStart).match(/(?:^|\s)@([^\s@{]*(?: [^\s@{]*)?)$/u);
        clearTimeout(this.timer);
        if (m) {
            this.timer = setTimeout(() => this.$wire.searchMentions(m[1], this.model), 250);
        } else if (this.$wire.mentionTarget === this.model && (this.$wire.mentionResults || []).length) {
            this.$wire.clearMentions();
        }
    },

    onEnter(e) {
        if (e.shiftKey || e.isComposing) return;
        e.preventDefault();
        if (!this.submit || !e.target.value.trim()) return;
        this.$wire.$set(this.model, e.target.value, false);
        this.$wire[this.submit]();
    },

    onKey(e) {
        if (this.open && !e.isComposing) {
            const list = this.$wire.mentionResults;
            const n = list.length;

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                this.active = (this.active + 1) % n;
                return this.paint();
            }
            if (e.key === 'ArrowUp') {
                e.preventDefault();
                this.active = (this.active - 1 + n) % n;
                return this.paint();
            }
            if ((e.key === 'Enter' || e.key === 'Tab') && !e.shiftKey) {
                e.preventDefault();
                const u = list[this.active] || list[0];
                return this.$wire.selectMention(u.id, u.name);
            }
            if (e.key === 'Escape') {
                e.preventDefault();
                return this.$wire.clearMentions();
            }
        }

        if (e.key === 'Enter') this.onEnter(e);
    },
}">

    <textarea x-ref="ta" wire:model="{{ $model }}" rows="{{ $rows }}" placeholder="{{ $placeholder }}"
        :style="h ? 'height:' + h + 'px' : ''" @input="onInput($event)" @keydown="onKey($event)"
        class="pd-field w-full resize-none rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm text-gray-900 outline-none
       placeholder:text-gray-400 transition
       dark:border-white/10 dark:bg-gray-800 dark:text-white dark:placeholder:text-gray-500"></textarea>

    {{-- mentioned people, in the mention color --}}
    <div class="mt-1.5 flex flex-wrap gap-1" x-show="used.length" x-cloak>
        <template x-for="n in used" :key="n">
            <span class="pd-mention" x-text="'@' + n"></span>
        </template>
    </div>
</div>
