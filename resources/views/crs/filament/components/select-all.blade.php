<style>
    /* only applies while this page's footer is mounted */
    body.select-all-label-page .fi-ta-record-content-ctn {
        align-items: center;
    }

    .fi-ta-content-ctn .fi-ta-content-header .fi-ta-page-checkbox {
        margin-block: calc(var(--spacing) * 4);
        margin-left: 1.1rem;
        /* Adjust this value (e.g., 0.75rem, 1rem, 1.25rem) until it aligns */
    }
</style>

<div class="hidden" x-data="{
    observer: null,

    apply() {
        document.querySelectorAll('.fi-ta-ctn').forEach((container) => {
            const master = container.querySelector('input[type=checkbox]');
            if (!master || master.dataset.labelAdded) return;

            master.dataset.labelAdded = 'true';

            const label = document.createElement('span');
            label.dataset.selectAllLabel = 'true';
            label.className = 'text-sm font-medium text-gray-600 dark:text-gray-300 cursor-pointer select-none';
            label.innerText = 'Select All';
            label.addEventListener('click', () => master.click());

            master.parentNode.insertBefore(label, master.nextSibling);
        });
    },

    init() {
        document.body.classList.add('select-all-label-page');
        this.apply();
        this.observer = new MutationObserver(() => this.apply());
        this.observer.observe(document.body, { childList: true, subtree: true });
    },

    destroy() {
        this.observer?.disconnect();
        this.observer = null;
        document.body.classList.remove('select-all-label-page');
        document.querySelectorAll('[data-select-all-label]').forEach((el) => el.remove());
        document.querySelectorAll('input[data-label-added]').forEach((el) => delete el.dataset.labelAdded);
    },
}">
</div>
