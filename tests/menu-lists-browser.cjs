async page => {
    const base = new URL(page.url()).origin;
    await page.route('**/orders/availability', route => route.fulfill({contentType: 'application/json', body: JSON.stringify({available: true, message: '', refresh_after: 1000})}));
    await page.setViewportSize({width: 1440, height: 1000});
    await page.goto(base + '/');
    await page.evaluate(() => document.fonts.ready);
    if (await page.locator('.menu__category').count() !== 4 || await page.locator('.menu-item').count() !== 12) throw new Error('List catalog missing');
    if (await page.locator('[data-occasions],a[href="#occasions"]').count()) throw new Error('Removed section/navigation remains');
    if (!await page.getByRole('navigation', {name: 'Основная навигация'}).getByRole('link', {name: 'Как добраться'}).count()) throw new Error('Navigation label');
    const beans = page.locator('[data-product="beans-250"]');
    if (await page.locator('[data-catalog-toggle][aria-controls="catalog-panel-beans"]').getAttribute('aria-expanded') === 'false') await page.locator('[data-catalog-toggle][aria-controls="catalog-panel-beans"]').press('Enter');
    await page.waitForFunction(() => !document.querySelector('#beans [data-catalog-panel]').getAnimations().length);
    await page.setViewportSize({width: 768, height: 1000});
    await beans.locator('summary').focus();
    await page.keyboard.press('Enter');
    if (!await beans.locator('.menu-item__description').isVisible()) throw new Error('Keyboard disclosure');
    await beans.locator('[data-order-add]').click();
    await page.locator('[data-order-open]').first().click();
    if (await page.locator('[data-order-counter]').first().innerText() !== '1') throw new Error('Add from list');
    if (!(await page.locator('[data-order-row="beans-250"]').innerText()).includes('690')) throw new Error('Price/cart mismatch');
    await page.keyboard.press('Escape');
    for (const width of [320, 375, 640, 715, 767, 768, 959, 960, 1024, 1199, 1200, 1920]) {
        await page.setViewportSize({width, height: 1000});
        await page.waitForFunction(() => !document.querySelector('[data-catalog-toggle]').hidden);
        await page.locator('[data-catalog-toggle][aria-expanded="false"]').evaluateAll(buttons => buttons.filter(button => !button.hidden).forEach(button => button.click()));
        await page.waitForFunction(() => [...document.querySelectorAll('[data-catalog-panel]')].every(node => !node.getAnimations().length));
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw new Error('Overflow ' + width);
        const count = await page.locator('[data-catalog-category]:visible .menu__products').evaluate(node => getComputedStyle(node).gridTemplateColumns.split(' ').length);
        if (count !== (width >= 960 ? 2 : 1)) throw new Error('List columns ' + width);
        const broken = await page.locator('[data-product-name]:visible').evaluateAll(nodes => {
            const result = [];
            for (const node of nodes) {
                const text = node.firstChild;
                for (const word of text.textContent.matchAll(/\p{L}+/gu)) {
                    const range = document.createRange();
                    range.setStart(text, word.index);
                    range.setEnd(text, word.index + word[0].length);
                    if (range.getClientRects().length > 1) result.push(word[0]);
                }
            }
            return result;
        });
        if (broken.length) throw new Error('Words squeezed across lines at ' + width + ': ' + broken.join(', '));
    }
    const palette = await page.evaluate(() => ({accent: getComputedStyle(document.documentElement).getPropertyValue('--color-accent').trim(), bg: getComputedStyle(document.documentElement).getPropertyValue('--color-bg').trim()}));
    if (palette.accent !== '#8b442d' || palette.bg !== '#f7f1e8') throw new Error('Original palette changed');
    const frame = page.locator('.location__map');
    if (await frame.getAttribute('title') !== 'Карта Екатеринбурга') throw new Error('Demo map must be a city overview');
    if (!(await frame.getAttribute('src')).includes('text=')) throw new Error('Map source');
    if (await page.getByRole('heading', {name: 'Как добраться', exact: true}).count()) throw new Error('Removed footer heading');
    if (await page.locator('#delivery + #location').count() !== 1 || await page.locator('footer iframe').count()) throw new Error('Map must follow delivery outside footer');
    const plainContext = await page.context().browser().newContext({javaScriptEnabled: false});
    const plain = await plainContext.newPage();
    await plain.goto(base + '/');
    if (await plain.locator('[data-product]').count() !== 12 || await plain.locator('[data-unit-price]').count() !== 12) throw new Error('No-JS catalog');
    if (!await plain.locator('[data-product="beans-250"] .menu-item__description').isVisible()) throw new Error('No-JS ingredients');
    await plainContext.close();
    await page.locator('[data-catalog-toggle][aria-controls="catalog-panel-coffee"]' ).click();
    await page.locator('#coffee').scrollIntoViewIfNeeded();
    await page.screenshot({path: 'var/menu-lists-desktop.png'});
    return 'PASS: lists, keyboard, cart, 320–1920px, unchanged palette, map, no-JS';
}
