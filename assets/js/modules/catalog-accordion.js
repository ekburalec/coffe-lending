/** Категории раскрываются на телефоне; на широком экране и без JS всё видно. */
export function initCatalogAccordion() {
    const root = document.querySelector('[data-catalog]');
    if (!root) return;
    const categories = [...root.querySelectorAll('[data-catalog-category]')];
    if (!categories.length) return;
    const links = root.querySelector('[data-catalog-links]');
    const mobile = window.matchMedia('(max-width: 767px)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const styles = getComputedStyle(document.documentElement);
    const duration = parseFloat(styles.getPropertyValue('--disclosure-duration'));
    const easing = styles.getPropertyValue('--disclosure-easing').trim();
    const initial = categories.find((category) => category.id === 'coffee') || categories[0];
    const productDetails = [...root.querySelectorAll('[data-product-details]')].map((details) => ({
        details,
        more: details.querySelector('[data-product-more]'),
        line: details.closest('[data-product]').querySelector('[data-product-focus]'),
        desktopExpanded: false,
    })).filter((item) => item.more && item.line);
    const groups = categories.map((category) => ({
        category,
        title: category.querySelector('[data-catalog-title]'),
        heading: category.querySelector('[data-catalog-heading]'),
        toggle: category.querySelector('[data-catalog-toggle]'),
        panel: category.querySelector('[data-catalog-panel]'),
        mobileExpanded: category === initial,
        animation: null,
    })).filter((group) => group.title && group.heading && group.toggle && group.panel);

    function settle(group, expanded) {
        group.panel.hidden = !expanded;
        group.panel.inert = !expanded;
        if (group.animation) {
            group.animation.onfinish = null;
            group.animation.cancel();
            group.animation = null;
        }
        group.panel.classList.remove('is-animating');
    }

    function setExpanded(group, expanded, animate = false) {
        const {panel, toggle} = group;
        const startHeight = panel.hidden ? 0 : panel.getBoundingClientRect().height;
        if (group.animation) {
            group.animation.onfinish = null;
            group.animation.cancel();
            group.animation = null;
        }
        if (mobile.matches) group.mobileExpanded = expanded;
        toggle.setAttribute('aria-expanded', String(expanded));
        if (!expanded && panel.contains(document.activeElement)) toggle.focus({preventScroll: true});
        panel.inert = !expanded;
        if (!animate || reducedMotion.matches || !panel.animate) {
            settle(group, expanded);
            return;
        }
        panel.hidden = false;
        panel.classList.add('is-animating');
        const endHeight = expanded ? panel.getBoundingClientRect().height : 0;
        group.animation = panel.animate(
            [{height: `${startHeight}px`}, {height: `${endHeight}px`}],
            {duration, easing, fill: 'both'},
        );
        group.animation.onfinish = () => settle(group, expanded);
    }

    function syncViewport() {
        const focused = document.activeElement;
        productDetails.forEach((item) => {
            if (mobile.matches && item.more.contains(focused)) item.line.focus({preventScroll: true});
            item.more.hidden = mobile.matches;
            item.details.open = mobile.matches || item.desktopExpanded;
        });
        const focusedLink = links?.contains(focused) ? focused.closest('a[href]') : null;
        const linkedGroup = focusedLink ? groups.find((group) => '#' + group.category.id === focusedLink.getAttribute('href')) : null;
        groups.forEach((group) => {
            if (mobile.matches && (group.panel.contains(focused) || group === linkedGroup)) group.mobileExpanded = true;
            group.heading.hidden = mobile.matches;
            group.toggle.hidden = !mobile.matches;
            setExpanded(group, !mobile.matches || group.mobileExpanded);
            if (!mobile.matches && focused === group.toggle) group.title.focus({preventScroll: true});
        });
        if (links) links.hidden = mobile.matches;
        if (mobile.matches && focusedLink) (linkedGroup || groups[0])?.toggle.focus({preventScroll: true});
    }

    function revealHash() {
        const group = groups.find((item) => '#' + item.category.id === window.location.hash);
        if (group && mobile.matches) setExpanded(group, true);
        return group;
    }

    groups.forEach((group) => {
        group.toggle.addEventListener('click', () => {
            if (mobile.matches) setExpanded(group, group.toggle.getAttribute('aria-expanded') !== 'true', true);
        });
    });
    productDetails.forEach((item) => {
        item.more.addEventListener('click', () => {
            if (!mobile.matches) item.desktopExpanded = !item.details.open;
        });
    });
    document.addEventListener('click', (event) => {
        if (!mobile.matches) return;
        const link = event.target.closest('a[href]');
        if (!link) return;
        const group = groups.find((item) => '#' + item.category.id === link.getAttribute('href'));
        if (group) setExpanded(group, true);
    });
    window.addEventListener('hashchange', revealHash);
    mobile.addEventListener('change', syncViewport);
    reducedMotion.addEventListener('change', () => {
        if (reducedMotion.matches) groups.forEach((group) => {
            if (group.animation) settle(group, group.toggle.getAttribute('aria-expanded') === 'true');
        });
    });
    syncViewport();
    const linked = revealHash();
    if (linked && mobile.matches) requestAnimationFrame(() => linked.category.scrollIntoView({block: 'start', behavior: 'instant'}));
}
