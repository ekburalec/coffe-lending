async page => {
    const base = new URL(page.url()).origin;
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        if (response.url().startsWith(base) && response.status() >= 400) errors.push(response.status() + ' ' + response.url());
    });
    await page.emulateMedia({reducedMotion: 'no-preference'});
    await page.setViewportSize({width: 1440, height: 1000});
    await page.route('**/orders/availability', route => route.fulfill({contentType: 'application/json', body: JSON.stringify({available: true, message: '', refresh_after: 1000})}));
    await page.goto(base + '/');
    if (await page.locator('#space h2').innerText() !== 'Кофейня для встреч и работы') throw new Error('Space heading');
    if (await page.locator('.space__fact').count() !== 3) throw new Error('Space facts');
    if (await page.locator('#delivery + #location').count() !== 1) throw new Error('Map must follow delivery');
    if (await page.locator('footer iframe').count()) throw new Error('Map remains in footer');
    const address = await page.locator('.location__address').innerText();
    if (!(await page.locator('.delivery__panel').first().innerText()).includes(address)) throw new Error('Repeated address differs');
    if (await page.locator('.location__map').getAttribute('title') !== 'Карта Екатеринбурга') throw new Error('Demo map overview');
    if (await page.getByRole('navigation', {name: 'Основная навигация'}).getByRole('link', {name: 'Как добраться'}).getAttribute('href') !== '#location') throw new Error('Location navigation');
    if (!await page.locator('[data-product="americano"] .menu-item__ingredients').isVisible()) throw new Error('Short ingredients hidden');
    if (await page.locator('[data-catalog-toggle][aria-controls="catalog-panel-desserts"]').getAttribute('aria-expanded') === 'false') await page.locator('[data-catalog-toggle][aria-controls="catalog-panel-desserts"]').press('Enter');
    await page.waitForFunction(() => !document.querySelector('#desserts [data-catalog-panel]').getAnimations().length);
    const longProduct = page.locator('[data-product="brownie"]');
    if (await longProduct.locator('.menu-item__ingredients').count()) throw new Error('Long ingredients should stay in details');
    if (!await longProduct.locator('summary').isHidden()) {
        await longProduct.locator('summary').focus();
        await page.keyboard.press('Enter');
    }
    if (!await longProduct.locator('.menu-item__description').isVisible()) throw new Error('Long ingredients keyboard');

    await page.locator('[data-catalog-toggle][aria-controls="catalog-panel-coffee"]' ).click();
    await page.locator('[data-order-add="americano"]').click();
    const action = page.getByRole('button', {name: 'Открыть корзину', exact: true});
    if (!await action.isVisible()) throw new Error('Cart action missing');
    if (await page.locator('[data-order-drawer]').evaluate(node => node.open)) throw new Error('Cart opened automatically');
    await action.focus();
    await page.waitForTimeout(4200);
    if (!await action.isVisible()) throw new Error('Focused toast disappeared');
    await page.keyboard.press('Enter');
    if (!await page.locator('[data-order-drawer]').evaluate(node => node.open)) throw new Error('Toast action did not open cart');
    await page.keyboard.press('Escape');
    if (!await page.locator('[data-order-open]').first().evaluate(node => node === document.activeElement)) throw new Error('Cart focus return');

    const faq = page.locator('[data-faq-item]').first();
    await faq.locator('summary').focus();
    await page.keyboard.press('Enter');
    await page.waitForFunction(() => !document.querySelector('[data-faq-item]').getAnimations({subtree: true}).length);
    if (!await faq.evaluate(node => node.open)) throw new Error('FAQ did not open');
    await page.keyboard.press('Enter');
    await page.keyboard.press('Enter');
    await page.keyboard.press('Enter');
    await page.waitForFunction(() => !document.querySelector('[data-faq-item]').getAnimations({subtree: true}).length);
    if (await faq.evaluate(node => node.open)) throw new Error('Rapid FAQ toggles');
    if (await faq.getAttribute('style')) throw new Error('FAQ inline styles');

    for (const width of [320, 375, 768, 960, 1440]) {
        await page.setViewportSize({width, height: 1000});
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw new Error('Overflow ' + width);
        const bounds = await page.locator('.location__map').boundingBox();
        if (Math.abs(bounds.x) > 1 || Math.abs(bounds.width - width) > 1) throw new Error('Map not full width ' + width);
        const columns = await page.locator('.site-footer__inner').evaluate(node => getComputedStyle(node).gridTemplateColumns.split(' ').length);
        if (columns !== (width >= 768 ? 3 : 1)) throw new Error('Footer columns ' + width);
    }
    await page.setViewportSize({width: 375, height: 900});
    const toggle = page.locator('[data-navigation-toggle]');
    const nav = page.locator('[data-navigation]');
    await toggle.click();
    await page.waitForFunction(() => !document.querySelector('[data-navigation]').getAnimations().length);
    await toggle.click();
    await toggle.click();
    await page.waitForFunction(() => !document.querySelector('[data-navigation]').getAnimations().length);
    if (!await nav.isVisible() || await nav.evaluate(node => node.inert)) throw new Error('Rapid menu toggles');
    await page.keyboard.press('Escape');
    if (!await nav.isHidden()) throw new Error('Escape menu');
    await toggle.click();
    await page.setViewportSize({width: 1440, height: 1000});
    await page.waitForFunction(() => document.querySelector('[data-navigation-toggle]').hidden && !document.querySelector('[data-navigation]').hidden);
    if (!await nav.isVisible() || !await toggle.isHidden()) throw new Error('Resize during menu transition');
    await page.setViewportSize({width: 375, height: 900});
    await page.waitForFunction(() => !document.querySelector('[data-navigation-toggle]').hidden && document.querySelector('[data-navigation]').hidden);
    await toggle.click();
    await nav.getByRole('link', {name: 'Как добраться'}).click();
    await page.waitForFunction(() => location.hash === '#location');
    if (!await nav.isHidden()) throw new Error('Anchor did not close menu');
    await page.waitForTimeout(500);
    if ((await page.locator('#location').boundingBox()).y < (await page.locator('[data-site-header]').boundingBox()).height - 1) throw new Error('Map anchor obscured by header');

    await page.emulateMedia({reducedMotion: 'reduce'});
    await toggle.click();
    if (await nav.evaluate(node => node.getAnimations().length)) throw new Error('Reduced motion menu');
    await page.keyboard.press('Escape');
    await faq.locator('summary').click();
    if (await faq.evaluate(node => node.getAnimations({subtree: true}).length)) throw new Error('Reduced motion FAQ');
    await page.locator('#location').scrollIntoViewIfNeeded();
    await page.screenshot({path: 'var/video-analysis/map-mobile.png'});
    await page.setViewportSize({width: 1440, height: 1000});
    await page.locator('#space').scrollIntoViewIfNeeded();
    await page.screenshot({path: 'var/video-analysis/space-desktop.png'});
    await page.locator('#location').scrollIntoViewIfNeeded();
    await page.screenshot({path: 'var/video-analysis/map-desktop.png'});

    const plainContext = await page.context().browser().newContext({javaScriptEnabled: false, viewport: {width: 320, height: 900}});
    const plain = await plainContext.newPage();
    await plain.goto(base + '/');
    if (!await plain.locator('[data-navigation]').isVisible()) throw new Error('No-JS navigation');
    if (!await plain.locator('[data-product="americano"] .menu-item__ingredients').isVisible()) throw new Error('No-JS short ingredients');
    await plain.locator('[data-faq-item] summary').first().click();
    if (!await plain.locator('[data-faq-item]').first().evaluate(node => node.open)) throw new Error('No-JS FAQ');
    if (await plain.locator('footer iframe').count()) throw new Error('No-JS footer map');
    await plainContext.close();
    if (errors.length) throw new Error(errors.join('\n'));
    return 'PASS: full-width map/address/anchors, three-column footer, short/long ingredients, actionable cart/focus, FAQ/menu rapid toggles, reduced motion, no JS, 320–1440px';
}
