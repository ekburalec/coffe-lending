async page => {
    const base = new URL(page.url()).origin;
    await page.goto(base + '/');
    if (await page.locator('.menu__category').count() !== 4 || await page.locator('.menu-item').count() !== 12) throw new Error('List catalog missing');
    if (await page.locator('[data-occasions],a[href="#occasions"]').count()) throw new Error('Removed section/navigation remains');
    if (!await page.getByRole('navigation', {name: 'Основная навигация'}).getByRole('link', {name: 'Как добраться'}).count()) throw new Error('Navigation label');
    const beans = page.locator('[data-product="beans-250"]');
    await beans.locator('summary').focus();
    await page.keyboard.press('Enter');
    if (!await beans.locator('.menu-item__description').isVisible()) throw new Error('Keyboard disclosure');
    await beans.locator('[data-order-add]').click();
    await page.locator('[data-order-open]').first().click();
    if (await page.locator('[data-order-counter]').first().innerText() !== '1') throw new Error('Add from list');
    if (!(await page.locator('[data-order-row="beans-250"]').innerText()).includes('690')) throw new Error('Price/cart mismatch');
    await page.keyboard.press('Escape');
    for (const width of [320, 375, 640, 960, 1200, 1920]) {
        await page.setViewportSize({width, height: 1000});
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw new Error('Overflow ' + width);
        const count = await page.locator('.menu__products').first().evaluate(node => getComputedStyle(node).gridTemplateColumns.split(' ').length);
        if (count !== (width >= 640 ? 2 : 1)) throw new Error('List columns ' + width);
    }
    const palette = await page.evaluate(() => ({accent: getComputedStyle(document.documentElement).getPropertyValue('--color-accent').trim(), bg: getComputedStyle(document.documentElement).getPropertyValue('--color-bg').trim()}));
    if (palette.accent !== '#8b442d' || palette.bg !== '#f7f1e8') throw new Error('Original palette changed');
    const frame = page.locator('.site-footer__map-frame');
    if (await frame.getAttribute('title') !== 'Карта Екатеринбурга') throw new Error('Demo map must be a city overview');
    if (!(await frame.getAttribute('src')).includes('text=')) throw new Error('Map source');
    if (await page.getByRole('heading', {name: 'Как добраться', exact: true}).count()) throw new Error('Removed footer heading');
    if (await page.locator('.site-footer__inner > .site-footer__location').count() !== 1) throw new Error('Map outside footer columns');
    const plainContext = await page.context().browser().newContext({javaScriptEnabled: false});
    const plain = await plainContext.newPage();
    await plain.goto(base + '/');
    if (await plain.locator('[data-product]').count() !== 12 || await plain.locator('[data-unit-price]').count() !== 12) throw new Error('No-JS catalog');
    await plain.locator('[data-product="beans-250"] summary').click();
    if (!await plain.locator('[data-product="beans-250"] .menu-item__description').isVisible()) throw new Error('No-JS ingredients');
    await plainContext.close();
    await page.locator('#coffee').scrollIntoViewIfNeeded();
    await page.screenshot({path: 'var/menu-lists-desktop.png'});
    return 'PASS: lists, keyboard, cart, 320–1920px, unchanged palette, map, no-JS';
}
