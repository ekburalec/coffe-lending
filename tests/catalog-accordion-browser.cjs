async page => {
    const base = new URL(page.url()).origin;
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        if (response.url().startsWith(base) && response.status() >= 400) errors.push(response.status() + ' ' + response.url());
    });
    let available = true;
    await page.route('**/orders/availability', route => route.fulfill({contentType: 'application/json', body: JSON.stringify({available, message: available ? '' : 'Приём заказов сейчас закрыт. Часы приёма: 08:00–22:00.', refresh_after: 250})}));
    await page.emulateMedia({reducedMotion: 'no-preference'});
    await page.setViewportSize({width: 375, height: 900});
    await page.goto(base + '/', {waitUntil: 'domcontentloaded'});
    await page.evaluate(() => document.fonts.ready);
    const coffee = page.locator('#coffee');
    const tea = page.locator('#tea');
    const desserts = page.locator('#desserts');
    const beans = page.locator('#beans');
    const settled = async () => await page.waitForFunction(() => [...document.querySelectorAll('[data-catalog-panel]')].every(node => !node.getAnimations().length));
    const expanded = async category => await category.locator('[data-catalog-toggle]').getAttribute('aria-expanded') === 'true';
    if (!await expanded(coffee) || await expanded(tea) || await expanded(desserts) || await expanded(beans)) throw new Error('Initial mobile state');
    if (!await page.locator('[data-catalog-links]').isHidden()) throw new Error('Duplicate mobile category navigation');
    if (await page.locator('[data-product] svg').count()) throw new Error('Product arrows remain');
    if (await coffee.locator('[data-product-more]:visible').count()) throw new Error('Mobile more controls should be hidden');
    if (!await coffee.locator('.menu-item__description').first().isVisible()) throw new Error('Mobile description should be visible immediately');
    const counts = await page.locator('[data-catalog-category]').evaluateAll(nodes => nodes.map(node => ({shown: Number(node.querySelector('.menu__category-count').textContent.replace(/\D/g,'')), actual: node.querySelectorAll('[data-product]').length})));
    if (counts.some(row => row.shown !== row.actual)) throw new Error('Counts are not based on visible catalog');

    await tea.scrollIntoViewIfNeeded();
    const motion = await tea.evaluate(async category => {
        const panel = category.querySelector('[data-catalog-panel]');
        const toggle = category.querySelector('[data-catalog-toggle]');
        const before = category.getBoundingClientRect().height;
        const scroll = scrollY;
        toggle.click();
        const first = {category: category.getBoundingClientRect().height, panel: panel.getBoundingClientRect().height};
        const frames = [];
        const start = performance.now();
        do {
            await new Promise(requestAnimationFrame);
            frames.push({height: category.getBoundingClientRect().height, scroll: scrollY});
            if (performance.now() - start > 2000) throw new Error('Catalog transition stalled');
        } while (panel.getAnimations().length || frames.length < 3);
        return {before, scroll, first, frames};
    });
    if (Math.abs(motion.first.category - motion.before) > 1 || motion.first.panel > 1) throw new Error('Category first-frame jump');
    if (motion.frames.some(frame => Math.abs(frame.scroll - motion.scroll) > 1)) throw new Error('Category changed page scroll');
    const finalHeight = motion.frames.at(-1).height;
    if (!motion.frames.some(frame => frame.height > motion.before + 2 && frame.height < finalHeight - 2)) throw new Error('No intermediate category heights');
    for (let i = 1; i < motion.frames.length; i++) if (motion.frames[i].height < motion.frames[i - 1].height - 1) throw new Error('Category flashes at completion');
    await tea.locator('[data-catalog-toggle]').click();
    await settled();

    await tea.locator('[data-catalog-toggle]').focus();
    await page.keyboard.press('Enter');
    await settled();
    if (!await expanded(tea) || !await expanded(coffee)) throw new Error('Multiple categories must stay open');
    await page.keyboard.press('Space');
    await settled();
    if (!await tea.locator('[data-catalog-panel]').isHidden()) throw new Error('Space did not close tea');
    await tea.locator('[data-catalog-toggle]').press('Enter');
    await tea.locator('[data-catalog-toggle]').press('Enter');
    await tea.locator('[data-catalog-toggle]').press('Enter');
    await settled();
    if (!await expanded(tea) || !await tea.locator('[data-catalog-panel]').isVisible()) throw new Error('Rapid toggles');

    await desserts.locator('[data-catalog-toggle]').click();
    await settled();
    if (!await desserts.locator('[data-product="brownie"] .menu-item__description').isVisible()) throw new Error('Mobile long ingredients require extra disclosure');
    await coffee.locator('[data-order-add="americano"]').click();
    await desserts.locator('[data-order-add="cheesecake"]').click();
    await desserts.locator('[data-order-add="cheesecake"]').focus();
    await desserts.locator('[data-catalog-toggle]').evaluate(node => node.click());
    await settled();
    if (!await desserts.locator('[data-catalog-toggle]').evaluate(node => node === document.activeElement)) throw new Error('Focus left inside collapsed category');
    await page.locator('[data-order-open]').first().click();
    const subtotal = Number((await page.locator('[data-order-subtotal]').innerText()).replace(/\D/g,''));
    if (subtotal !== 510) throw new Error('Cart changed when category collapsed: ' + subtotal);
    await page.keyboard.press('Escape');
    await page.waitForFunction(() => document.activeElement === document.querySelector('[data-order-open]') && !document.querySelector('[data-order-drawer]').open);
    if (await page.locator('[data-order-counter]').first().innerText() !== '2') throw new Error('Cart quantity changed');

    await tea.locator('[data-catalog-toggle]').focus();
    await page.setViewportSize({width: 1440, height: 1000});
    await page.waitForFunction(() => document.querySelector('[data-catalog-toggle]').hidden);
    if (await page.locator('[data-catalog-panel]:visible').count() !== 4 || !await page.locator('[data-catalog-links]').isVisible()) throw new Error('Desktop must show all categories');
    if (!await tea.locator('[data-catalog-title]').evaluate(node => node === document.activeElement)) throw new Error('Desktop focus transfer');
    const desktopDetails = beans.locator('[data-product-details]').first();
    if (await desktopDetails.evaluate(node => node.open)) throw new Error('Desktop descriptions should start collapsed');
    await beans.locator('[data-unit-price]').first().click();
    if (await desktopDetails.evaluate(node => node.open)) throw new Error('Price still acts as a disclosure');
    await page.setViewportSize({width: 375, height: 900});
    await page.waitForFunction(() => !document.querySelector('[data-catalog-toggle]').hidden);
    if (!await expanded(tea) || await expanded(desserts)) throw new Error('Mobile choices not preserved after resize');

    await page.setViewportSize({width: 1440, height: 1000});
    await page.waitForFunction(() => document.querySelector('[data-catalog-toggle]').hidden);
    await beans.locator('summary').first().focus();
    await page.setViewportSize({width: 375, height: 900});
    await page.waitForFunction(() => !document.querySelector('[data-catalog-toggle]').hidden);
    if (!await expanded(beans) || !await beans.locator('[data-product-focus]').first().evaluate(node => node === document.activeElement)) throw new Error('Focused content hidden on resize');

    await page.goto(base + '/#desserts', {waitUntil: 'domcontentloaded'});
    await page.waitForFunction(() => document.querySelector('#desserts [data-catalog-toggle]').getAttribute('aria-expanded') === 'true');
    await page.waitForTimeout(100);
    if ((await desserts.boundingBox()).y < (await page.locator('[data-site-header]').boundingBox()).height - 1) throw new Error('Initial hash under fixed header');
    await page.evaluate(() => {location.hash = '#tea';});
    await page.waitForFunction(() => document.querySelector('#tea [data-catalog-toggle]').getAttribute('aria-expanded') === 'true');
    await page.locator('[data-catalog-links] a[href="#beans"]').evaluate(node => node.click());
    await page.waitForFunction(() => document.querySelector('#beans [data-catalog-toggle]').getAttribute('aria-expanded') === 'true');

    await coffee.locator('[data-order-add="americano"]').focus();
    available = false;
    await page.waitForFunction(() => document.querySelector('[data-order-preview]').dataset.orderAvailable === '0');
    if (await page.locator('[data-order-add]:visible').count()) throw new Error('Closed acceptance exposes add buttons');
    if (!await coffee.locator('[data-product-focus]').first().evaluate(node => node === document.activeElement)) throw new Error('Acceptance focus fallback');
    await tea.locator('[data-catalog-toggle]').click();
    await settled();
    await tea.locator('[data-catalog-toggle]').click();
    await settled();
    if (!await tea.getByText('Состав:', {exact: false}).first().isVisible()) throw new Error('Ingredients inaccessible after closing orders');
    available = true;
    await page.waitForFunction(() => document.querySelector('[data-order-preview]').dataset.orderAvailable === '1');

    for (const width of [320, 375, 640, 767, 768, 1440]) {
        await page.setViewportSize({width, height: 1000});
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw new Error('Overflow ' + width);
    }
    await page.emulateMedia({reducedMotion: 'reduce'});
    await page.setViewportSize({width: 375, height: 900});
    await page.waitForFunction(() => !document.querySelector('[data-catalog-toggle]').hidden);
    await beans.locator('[data-catalog-toggle]').click();
    if (await beans.locator('[data-catalog-panel]').evaluate(node => node.getAnimations().length)) throw new Error('Reduced motion animation');
    await page.goto(base + '/#menu', {waitUntil: 'domcontentloaded'});
    await page.reload({waitUntil: 'domcontentloaded'});
    await page.evaluate(() => document.fonts.ready);
    await page.locator('[data-catalog]').screenshot({path: 'var/video-analysis/catalog-accordion-mobile.png'});
    await page.setViewportSize({width: 1440, height: 1000});
    await page.waitForFunction(() => document.querySelector('[data-catalog-toggle]').hidden);
    await page.locator('[data-catalog]').screenshot({path: 'var/video-analysis/catalog-accordion-desktop.png'});

    const plainContext = await page.context().browser().newContext({javaScriptEnabled: false, viewport: {width: 320, height: 900}});
    const plain = await plainContext.newPage();
    await plain.goto(base + '/', {waitUntil: 'domcontentloaded'});
    if (await plain.locator('[data-catalog-panel]:visible').count() !== 4 || !await plain.locator('[data-catalog-links]').isVisible()) throw new Error('No-JS catalog not fully visible');
    if (await plain.locator('[data-catalog-toggle]:visible').count()) throw new Error('No-JS controls visible');
    if (!await plain.locator('#beans .menu-item__description').first().isVisible()) throw new Error('No-JS product details');
    await plainContext.close();
    await page.unroute('**/orders/availability');
    if (errors.length) throw new Error(errors.join('\n'));
    return 'PASS: mobile accordion/multiple panels/counts, keyboard/rapid toggles, cart persistence, resize/focus, hash navigation, 22:00 acceptance, 320–1440px, reduced motion, no JS';
}
