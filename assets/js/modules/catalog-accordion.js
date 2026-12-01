/** Фотокатегории: вертикальные панели рядом, один выбранный раздел. */
export function initCatalogAccordion() {
    const root = document.querySelector('[data-catalog]');
    const covers = root?.querySelector('[data-catalog-covers]');
    if (!root || !covers) return;
    const links = root.querySelector('[data-catalog-links]');
    const compact = window.matchMedia('(max-width: 1023px)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const styles = getComputedStyle(document.documentElement);
    const duration = parseFloat(styles.getPropertyValue('--disclosure-duration'));
    const easing = styles.getPropertyValue('--disclosure-easing').trim();
    const shift = styles.getPropertyValue('--menu-cover-panel-shift').trim();
    const groups = [...root.querySelectorAll('[data-catalog-category]')].map((category) => ({
        category,
        title: category.querySelector('[data-catalog-title]'),
        heading: category.querySelector('[data-catalog-heading]'),
        toggle: category.querySelector('[data-catalog-toggle]'),
        panel: category.querySelector('[data-catalog-panel]'),
    })).filter(group => group.title && group.heading && group.toggle && group.panel);
    if (!groups.length) return;
    const productDetails = [...root.querySelectorAll('[data-product-details]')].map(details => ({
        details,
        more: details.querySelector('[data-product-more]'),
        line: details.closest('[data-product]').querySelector('[data-product-focus]'),
        compactExpanded: false,
    })).filter(item => item.more && item.line);
    let selected = null;
    let panelAnimation = null;

    function selectCategory(group, animate = true) {
        if (group === selected) return;
        if (panelAnimation) {
            panelAnimation.cancel();
            panelAnimation = null;
        }
        if (selected?.category.contains(document.activeElement)) group.toggle.focus({preventScroll: true});
        selected = group;
        groups.forEach(item => {
            const active = item === group;
            item.toggle.setAttribute('aria-expanded', String(active));
            item.toggle.setAttribute('aria-disabled', String(active));
            item.title.classList.toggle('is-active', active);
            item.category.hidden = !active;
            item.panel.hidden = !active;
            item.panel.inert = !active;
        });
        if (animate && !reducedMotion.matches && group.panel.animate) {
            panelAnimation = group.panel.animate(
                [{opacity: 0, transform: `translateY(${shift})`}, {opacity: 1, transform: 'translateY(0)'}],
                {duration, easing},
            );
            panelAnimation.onfinish = () => { panelAnimation = null; };
        }
    }

    function syncProductDetails() {
        const focused = document.activeElement;
        productDetails.forEach(item => {
            if (!compact.matches && item.more.contains(focused)) item.line.focus({preventScroll: true});
            item.more.hidden = !compact.matches;
            item.details.open = !compact.matches || item.compactExpanded;
        });
        if (panelAnimation) {
            panelAnimation.cancel();
            panelAnimation = null;
        }
    }

    function revealHash() {
        const group = groups.find(item => '#' + item.category.id === window.location.hash);
        if (group) selectCategory(group, false);
        return group;
    }

    groups.forEach(group => {
        group.heading.hidden = true;
        group.toggle.hidden = false;
        group.category.querySelector('[data-catalog-selection-title]').hidden = false;
        covers.appendChild(group.title);
        group.toggle.addEventListener('click', () => selectCategory(group));
    });
    covers.addEventListener('keydown', event => {
        const index = groups.findIndex(group => group.toggle === event.target);
        if (index < 0 || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? groups.length - 1
            : (index + (event.key === 'ArrowRight' ? 1 : -1) + groups.length) % groups.length;
        groups[next].toggle.focus({preventScroll: true});
        selectCategory(groups[next]);
    });
    productDetails.forEach(item => {
        item.more.addEventListener('click', () => {
            if (compact.matches) item.compactExpanded = !item.details.open;
        });
    });
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link) return;
        const group = groups.find(item => '#' + item.category.id === link.getAttribute('href'));
        if (group) selectCategory(group, false);
    });
    window.addEventListener('hashchange', revealHash);
    compact.addEventListener('change', syncProductDetails);
    reducedMotion.addEventListener('change', () => {
        if (reducedMotion.matches && panelAnimation) {
            panelAnimation.cancel();
            panelAnimation = null;
        }
    });
    root.classList.add('is-image-accordion');
    covers.hidden = false;
    if (links) links.hidden = true;
    syncProductDetails();
    selectCategory(groups.find(group => group.category.id === 'coffee') || groups[0], false);
    const linked = revealHash();
    if (linked) requestAnimationFrame(() => linked.category.scrollIntoView({block: 'start', behavior: 'instant'}));
}
