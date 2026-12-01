/** Однократное появление блоков, без скрытия контента до запуска JS. */
export function initScrollReveal() {
    const blocks = document.querySelectorAll('[data-scroll-reveal]');
    if (!blocks.length || document.body.hasAttribute('data-visual-preview') || !('IntersectionObserver' in window)) return;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    if (reducedMotion.matches) return;

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            observer.unobserve(entry.target);
            if (!entry.target.contains(document.activeElement)) {
                entry.target.classList.add('is-revealing');
            }
            entry.target.classList.remove('is-reveal-pending');
        });
    }, {rootMargin: '0px 0px -64px 0px'});

    blocks.forEach((block) => {
        // Не анимируем первый экран, восстановленную прокрутку и начальный якорь.
        if (block.getBoundingClientRect().top < window.innerHeight) return;
        block.addEventListener('animationend', () => block.classList.remove('is-revealing'));
        block.addEventListener('focusin', () => {
            observer.unobserve(block);
            block.classList.remove('is-revealing', 'is-reveal-pending');
        });
        observer.observe(block);
        block.classList.add('is-reveal-pending');
    });

    reducedMotion.addEventListener('change', () => {
        if (!reducedMotion.matches) return;
        observer.disconnect();
        blocks.forEach((block) => block.classList.remove('is-revealing', 'is-reveal-pending'));
    });
}
