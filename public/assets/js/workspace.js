'use strict';

// Spec 003 §3.1: workspace figures count up once on load. The final number is already in the
// HTML, so nothing changes without JavaScript or when reduced motion is requested (AC-28).
(() => {
    if (!window.matchMedia('(prefers-reduced-motion: no-preference)').matches) {
        return;
    }
    const figures = document.querySelectorAll('.figure-value[data-count]');
    const format = new Intl.NumberFormat('en-PH');
    const duration = 900;

    figures.forEach((figure, index) => {
        const target = Number.parseInt(figure.dataset.count ?? '', 10);
        if (!Number.isFinite(target) || target <= 0) {
            return;
        }
        // Screen readers get the final number immediately, not every step.
        figure.setAttribute('aria-label', format.format(target));
        figure.textContent = '0';
        const delay = 150 + index * 90;
        let start = null;

        const step = (time) => {
            start ??= time + delay;
            const progress = Math.min(Math.max((time - start) / duration, 0), 1);
            const eased = 1 - Math.pow(1 - progress, 3);
            figure.textContent = format.format(Math.round(target * eased));
            if (progress < 1) {
                requestAnimationFrame(step);
            } else {
                figure.removeAttribute('aria-label');
            }
        };
        requestAnimationFrame(step);
    });
})();
