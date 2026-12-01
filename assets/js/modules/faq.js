/** Плавное раскрытие native details без inline-стилей и потери работы без JS. */
export function initFaq() {
    const items = document.querySelectorAll('[data-faq-item]');
    if (!items.length || !Element.prototype.animate) return;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const styles = getComputedStyle(document.documentElement);
    const duration = parseFloat(styles.getPropertyValue('--disclosure-duration'));
    const easing = styles.getPropertyValue('--disclosure-easing').trim();

    items.forEach((item) => {
        const summary = item.querySelector('summary');
        const content = item.querySelector('[data-faq-content]');
        if (!summary || !content) return;
        let animation = null;
        let expanded = item.open;

        function settle() {
            item.open = expanded;
            if (animation) {
                animation.onfinish = null;
                animation.cancel();
                animation = null;
            }
        }

        summary.addEventListener('click', (event) => {
            event.preventDefault();
            expanded = animation ? !expanded : !item.open;
            const startHeight = item.open ? content.getBoundingClientRect().height : 0;
            if (animation) {
                animation.onfinish = null;
                animation.cancel();
            }
            if (reducedMotion.matches) {
                settle();
                return;
            }
            item.open = true;
            const endHeight = expanded ? content.getBoundingClientRect().height : 0;
            animation = content.animate(
                [{height: `${startHeight}px`}, {height: `${endHeight}px`}],
                {duration, easing, fill: 'both'},
            );
            animation.onfinish = settle;
        });
        reducedMotion.addEventListener('change', () => {
            if (animation && reducedMotion.matches) settle();
        });
    });
}
