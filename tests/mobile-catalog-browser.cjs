async page => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const checks = [];
    await page.emulateMedia({reducedMotion: 'no-preference'});
    for (const width of [320, 375, 640, 767]) {
        await page.setViewportSize({width, height: 900});
        await page.goto('http://localhost:8090/?mobile-check=' + width + '#menu', {waitUntil: 'domcontentloaded'});
        await page.evaluate(() => document.fonts.ready);
        const buttons = page.locator('[data-catalog-toggle]');
        if (await buttons.first().getAttribute('aria-expanded') !== 'true') throw Error('Coffee not open');
        for (const button of await buttons.all()) {
            const geometry = await button.evaluate(node => {
                const title = node.querySelector('.menu__category-label');
                const bounds = node.getBoundingClientRect();
                const label = title.getBoundingClientRect();
                return {height: bounds.height, transform: getComputedStyle(title).transform, inside: label.left >= bounds.left && label.right <= bounds.right, local: node.closest('[data-catalog-category]') !== null};
            });
            if (geometry.height !== 96 || geometry.transform !== 'none' || !geometry.inside || !geometry.local) throw Error(JSON.stringify({width, geometry}));
            if (await button.getAttribute('aria-expanded') !== 'true') await button.click();
            await page.waitForTimeout(350);
            if (await page.locator('[data-catalog-panel]:visible').count() !== 1) throw Error('Multiple panels');
            await button.click();
            await page.waitForTimeout(350);
            if (await page.locator('[data-catalog-panel]:visible').count()) throw Error('Did not collapse');
        }
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw Error('Overflow ' + width);
        checks.push('Vertical headings and open/close at ' + width);
    }
    const coffee = page.locator('#coffee [data-catalog-toggle]');
    await coffee.focus();
    await page.keyboard.press('ArrowDown');
    if (!await page.locator('#tea [data-catalog-toggle]').evaluate(node => node === document.activeElement)) throw Error('Arrow navigation');
    await page.keyboard.press('Enter');
    await page.waitForTimeout(350);
    if (await page.locator('#tea [data-catalog-toggle]').getAttribute('aria-expanded') !== 'true') throw Error('Keyboard open');
    for (const width of [768, 1440, 375]) {
        await page.setViewportSize({width, height: 900});
        if (await page.locator('[data-catalog-toggle][aria-expanded="true"]').count() !== 1) throw Error('Selection lost');
        const tea = page.locator('[data-catalog-toggle][aria-controls="catalog-panel-tea"]');
        if (await tea.getAttribute('aria-expanded') !== 'true') throw Error('Tea lost on resize');
        if (width >= 768 && await page.locator('[data-catalog-covers] [data-catalog-toggle]').count() !== 4) throw Error('Desktop covers missing');
    }
    await page.emulateMedia({reducedMotion: 'reduce'});
    await page.goto('http://localhost:8090/#desserts');
    if (await page.locator('#desserts [data-catalog-toggle]').getAttribute('aria-expanded') !== 'true') throw Error('Hash selection');
    await page.locator('#desserts [data-catalog-toggle]').click();
    if (await page.locator('[data-catalog-panel]:visible').count()) throw Error('Reduced motion did not settle');
    checks.push('Keyboard, hash, resize selection and reduced motion');
    await page.goto('http://localhost:8090/#coffee');
    await page.locator('[data-catalog]').screenshot({path: 'var/mobile-catalog-375.png'});
    const context = await page.context().browser().newContext({javaScriptEnabled: false, viewport: {width: 320, height: 900}});
    const noJs = await context.newPage();
    await noJs.goto('http://localhost:8090/');
    if (await noJs.locator('[data-catalog-panel]:visible').count() !== 4) throw Error('No-JS content missing');
    await context.close();
    if (errors.length) throw Error(errors.join('\n'));
    checks.push('No-JS content available; no JS errors');
    return checks;
}
