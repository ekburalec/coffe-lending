/** Доступная мобильная навигация. Без JS ссылки остаются видимыми. */
export function initSiteNavigation() {
    const header = document.querySelector('[data-site-header]');
    if (!header) return;
    const navigation = header.querySelector('[data-navigation]');
    const toggle = header.querySelector('[data-navigation-toggle]');
    if (!navigation || !toggle) return;
    if (!navigation.querySelector('a')) {
        navigation.hidden = true;
        toggle.hidden = true;
        return;
    }
    const desktop = window.matchMedia('(min-width: 960px)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const styles = getComputedStyle(document.documentElement);
    const duration = parseFloat(styles.getPropertyValue('--disclosure-duration'));
    const easing = styles.getPropertyValue('--disclosure-easing').trim();
    let animation = null;

    function setOpen(open, animate = false) {
        const startHeight = navigation.hidden ? 0 : navigation.getBoundingClientRect().height;
        const startBox = getComputedStyle(navigation);
        const startFrame = {
            height: `${startHeight}px`,
            opacity: navigation.hidden ? '0' : startBox.opacity,
            paddingTop: navigation.hidden ? '0px' : startBox.paddingTop,
            borderTopWidth: navigation.hidden ? '0px' : startBox.borderTopWidth,
            marginTop: navigation.hidden ? '0px' : startBox.marginTop,
        };
        if (animation) {
            animation.onfinish = null;
            animation.cancel();
            animation = null;
        }
        navigation.classList.remove('is-animating');
        navigation.inert = !open && !desktop.matches;
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute(
            'aria-label',
            open ? toggle.dataset.labelClose : toggle.dataset.labelOpen,
        );
        if (!animate || desktop.matches || reducedMotion.matches || !navigation.animate) {
            navigation.hidden = !open && !desktop.matches;
            return;
        }
        navigation.hidden = false;
        const endHeight = open ? navigation.getBoundingClientRect().height : 0;
        const box = getComputedStyle(navigation);
        navigation.classList.add('is-animating');
        animation = navigation.animate(
            [
                startFrame,
                {height: `${endHeight}px`, opacity: open ? 1 : 0, paddingTop: open ? box.paddingTop : '0px', borderTopWidth: open ? box.borderTopWidth : '0px', marginTop: open ? box.marginTop : '0px'},
            ],
            {duration, easing, fill: 'both'},
        );
        animation.onfinish = () => {
            navigation.hidden = !open;
            navigation.classList.remove('is-animating');
            animation.cancel();
            animation = null;
        };
    }

    function syncViewport() {
        const focusWasInside = navigation.contains(document.activeElement);
        const focusWasToggle = document.activeElement === toggle;
        toggle.hidden = desktop.matches;
        setOpen(desktop.matches);
        if (!desktop.matches && focusWasInside) toggle.focus();
        if (desktop.matches && focusWasToggle) navigation.querySelector('a').focus();
    }

    toggle.addEventListener('click', () =>
        setOpen(toggle.getAttribute('aria-expanded') !== 'true', true),
    );
    navigation.addEventListener('click', (event) => {
        if (!desktop.matches && event.target.closest('a')) setOpen(false);
    });
    header.addEventListener('keydown', (event) => {
        if (
            event.key === 'Escape' &&
            !desktop.matches &&
            toggle.getAttribute('aria-expanded') === 'true'
        ) {
            setOpen(false);
            toggle.focus();
        }
    });
    desktop.addEventListener('change', syncViewport);
    reducedMotion.addEventListener('change', () => {
        if (animation && reducedMotion.matches) setOpen(toggle.getAttribute('aria-expanded') === 'true');
    });
    syncViewport();
}
