<div hidden x-data="{
    dispose: null,

    init() {
        const modal = this.$el.closest('.program-import-window');
        const reviewIsActive = () => !!modal.querySelector('.program-import-review-step.fi-active');
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        let reviewing = reviewIsActive();
        let previousHeight = modal.offsetHeight;
        let animation;

        const resizeObserver = new ResizeObserver(() => {
            if (!animation) previousHeight = modal.offsetHeight;
        });
        resizeObserver.observe(modal);

        const stepObserver = new MutationObserver((records) => {
            if (!records.some(({ target }) => target.matches('.program-import-review-step'))) return;

            const nextReviewing = reviewIsActive();
            if (nextReviewing === reviewing) return;

            reviewing = nextReviewing;
            const from = animation ? modal.offsetHeight : previousHeight;
            animation?.cancel();
            animation = null;
            const to = modal.offsetHeight;
            previousHeight = to;

            if (reducedMotion.matches || !from || !to || from === to) return;

            animation = modal.animate(
                [{ blockSize: `${from}px` }, { blockSize: `${to}px` }],
                { duration: 280, easing: 'cubic-bezier(.2, .7, .25, 1)' },
            );
            animation.onfinish = () => {
                animation = null;
                previousHeight = modal.offsetHeight;
            };
        });
        stepObserver.observe(modal, { subtree: true, attributes: true, attributeFilter: ['class'] });

        this.dispose = () => {
            stepObserver.disconnect();
            resizeObserver.disconnect();
            animation?.cancel();
        };
    },

    destroy() {
        this.dispose?.();
    },
}"></div>

@once
    <style>
        .program-import-window:has(.program-import-review-step.fi-active) {
            block-size: min(48rem, calc(100dvh - 2rem));
            max-height: calc(100dvh - 2rem);
            overflow: hidden;
        }

        .program-import-window:has(.program-import-review-step.fi-active) > .fi-modal-content {
            flex: 1 1 0;
            min-block-size: 0;
            overflow: hidden;
            padding-block: .875rem;
        }

        /* Include Filament's grid wrappers in the flex layout so height reaches the review list. */
        .program-import-window .fi-modal-content :is(div, form, fieldset):has(.program-import-review-step.fi-active),
        .program-import-window .program-import-review-step.fi-active,
        .program-import-window .program-import-review-step.fi-active :is(div, form, fieldset):has(.program-import-review-modal) {
            display: flex;
            flex: 1 1 0;
            flex-direction: column;
            min-block-size: 0;
        }

        .program-import-window .fi-sc-wizard > :is(.fi-sc-wizard-header, .fi-sc-wizard-footer) {
            flex: none;
        }

        .program-import-window .fi-sc-wizard-header-step-btn {
            padding-block: .625rem;
        }

        .program-import-window .fi-sc-wizard-step.fi-active {
            margin-block-start: .875rem;
        }

        .program-import-window .fi-sc-wizard-footer {
            padding-block: .625rem;
            border-block-start: 1px solid #e4e4e7;
            background: #fff;
        }

        .program-import-window:has(.program-import-review-step.fi-active) .fi-sc-wizard-footer {
            margin-block-start: .375rem;
        }

        .dark .program-import-window .fi-sc-wizard-footer {
            background: #18181b;
            border-block-start-color: #3f3f46;
        }

        @media (max-width: 639px) {
            .program-import-window > .fi-modal-content {
                padding-inline: 1rem;
            }
        }

        @media (prefers-reduced-motion: no-preference) {
            .program-import-window .fi-sc-wizard-step.fi-active,
            .program-import-window .fi-sc-wizard-footer > :not(.fi-hidden) {
                animation: program-import-step-in 180ms ease-out both;
            }
        }

        @keyframes program-import-step-in {
            from { opacity: 0; }
            to { opacity: 1; }
        }
    </style>
@endonce
