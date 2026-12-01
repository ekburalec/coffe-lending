/** Фотокатегории рядом на широком экране, вертикальный аккордеон на телефоне. */
export function initCatalogAccordion() {
    const root = document.querySelector('[data-catalog]');
    const covers = root?.querySelector('[data-catalog-covers]');
    if (!root || !covers) return;
    const links = root.querySelector('[data-catalog-links]');
    const compact = window.matchMedia('(max-width: 1023px)');
    const mobile = window.matchMedia('(max-width: 767px)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const styles = getComputedStyle(document.documentElement);
    const duration = parseFloat(styles.getPropertyValue('--disclosure-duration'));
    const easing = styles.getPropertyValue('--disclosure-easing').trim();
    const shift = styles.getPropertyValue('--menu-cover-panel-shift').trim();
    const mobileDuration = parseFloat(styles.getPropertyValue('--menu-mobile-duration'));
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
    let mobileAnimation = null;

    function settleMobileAnimation() {
        if (!mobileAnimation) return;
        const {animation, group, expanded} = mobileAnimation;
        animation.onfinish = null;
        animation.cancel();
        group.panel.hidden = !expanded;
        group.panel.classList.remove('is-animating');
        mobileAnimation = null;
    }

    function animateMobilePanel(group, expanded) {
        if (reducedMotion.matches || !group.panel.animate) return;
        group.panel.hidden = false;
        group.panel.classList.add('is-animating');
        const height = group.panel.getBoundingClientRect().height;
        const animation = group.panel.animate(
            [{height: expanded ? '0px' : `${height}px`}, {height: expanded ? `${height}px` : '0px'}],
            {duration: mobileDuration, easing, fill: 'both'},
        );
        mobileAnimation = {animation, group, expanded};
        animation.onfinish = settleMobileAnimation;
    }

    function selectCategory(group, animate = true) {
        if (group === selected && (!mobile.matches || !animate)) return;
        const previous = selected;
        const next = mobile.matches && group === selected ? null : group;
        const toggleWasVisible = group.toggle.getBoundingClientRect().top >= 0
            && group.toggle.getBoundingClientRect().bottom <= window.innerHeight;
        settleMobileAnimation();
        if (panelAnimation) {
            panelAnimation.cancel();
            panelAnimation = null;
        }
        if (selected?.panel.contains(document.activeElement)) group.toggle.focus({preventScroll: true});
        selected = next;
        groups.forEach(item => {
            const active = item === next;
            item.toggle.setAttribute('aria-expanded', String(active));
            if (mobile.matches) item.toggle.removeAttribute('aria-disabled');
            else item.toggle.setAttribute('aria-disabled', String(active));
            item.title.classList.toggle('is-active', active);
            item.category.hidden = !mobile.matches && !active;
            item.panel.hidden = !active;
            item.panel.inert = !active;
        });
        if (mobile.matches) {
            if (animate) animateMobilePanel(next || previous, Boolean(next));
            if (animate && toggleWasVisible) {
                const header = document.querySelector('[data-site-header]');
                if (group.toggle.getBoundingClientRect().top < (header?.getBoundingClientRect().bottom || 0)) {
                    group.title.scrollIntoView({block: 'start', behavior: 'instant'});
                }
            }
            return;
        }
        if (animate && !reducedMotion.matches && group.panel.animate) {
            panelAnimation = group.panel.animate(
                [{opacity: 0, transform: `translateY(${shift})`}, {opacity: 1, transform: 'translateY(0)'}],
                {duration, easing},
            );
            panelAnimation.onfinish = () => { panelAnimation = null; };
        }
    }

    function syncProductDetails() {
        settleMobileAnimation();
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

    function syncLayout() {
        const focused = document.activeElement;
        settleMobileAnimation();
        if (panelAnimation) {
            panelAnimation.cancel();
            panelAnimation = null;
        }
        groups.forEach(group => {
            if (mobile.matches) group.category.insertBefore(group.title, group.panel);
            else covers.appendChild(group.title);
            group.category.querySelector('[data-catalog-selection-title]').hidden = mobile.matches;
        });
        covers.hidden = mobile.matches;
        const group = selected || groups.find(item => item.category.id === 'coffee') || groups[0];
        selected = null;
        selectCategory(group, false);
        if (root.contains(focused) && focused !== document.activeElement && !focused.closest('[hidden]')) focused.focus({preventScroll: true});
    }

    groups.forEach(group => {
        group.heading.hidden = true;
        group.toggle.hidden = false;
        group.category.querySelector('[data-catalog-selection-title]').hidden = false;
        covers.appendChild(group.title);
        group.toggle.addEventListener('click', () => selectCategory(group));
    });
    root.addEventListener('keydown', event => {
        const index = groups.findIndex(group => group.toggle === event.target);
        const backward = mobile.matches ? 'ArrowUp' : 'ArrowLeft';
        const forward = mobile.matches ? 'ArrowDown' : 'ArrowRight';
        if (index < 0 || ![backward, forward, 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? groups.length - 1
            : (index + (event.key === forward ? 1 : -1) + groups.length) % groups.length;
        groups[next].toggle.focus({preventScroll: true});
        if (!mobile.matches) selectCategory(groups[next]);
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
    mobile.addEventListener('change', syncLayout);
    reducedMotion.addEventListener('change', () => {
        if (reducedMotion.matches) settleMobileAnimation();
        if (reducedMotion.matches && panelAnimation) {
            panelAnimation.cancel();
            panelAnimation = null;
        }
    });
    root.classList.add('is-image-accordion');
    covers.hidden = false;
    if (links) links.hidden = true;
    syncProductDetails();
    syncLayout();
    const linked = revealHash();
    if (linked) requestAnimationFrame(() => linked.category.scrollIntoView({block: 'start', behavior: 'instant'}));
}
