async page => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const results = [];
    await page.emulateMedia({reducedMotion: 'reduce'});
    for (const width of [1440, 375, 320]) {
        await page.setViewportSize({width, height: 900});
        await page.goto('http://localhost:8090/', {waitUntil: 'domcontentloaded'});
        await page.evaluate(() => document.fonts.ready);
        const link = page.locator('#delivery .delivery__panel a[href="#location"]');
        if (await link.count() !== 1 || await link.innerText() !== 'Как нас найти') throw Error('Missing pickup link');
        if (await page.locator('#delivery a[href="#menu"]').count()) throw Error('Old menu link remains');
        const pickup = await page.locator('#delivery .delivery__panel').first().innerText();
        const address = await page.locator('#location address').innerText();
        if (pickup.includes(address) || pickup.includes('Ежедневно')) throw Error('Duplicate contact details');
        await link.click();
        await page.waitForTimeout(100);
        const layout = await page.evaluate(() => {
            const delivery = document.querySelector('#delivery');
            const location = document.querySelector('#location');
            const heading = document.querySelector('#location-title').getBoundingClientRect();
            const header = document.querySelector('[data-site-header]').getBoundingClientRect();
            const map = document.querySelector('.location__map').getBoundingClientRect();
            return {
                hash: location.id === window.location.hash.slice(1),
                headingVisible: heading.top >= header.bottom - 2,
                sameBackground: getComputedStyle(delivery).backgroundColor === getComputedStyle(location).backgroundColor,
                bottomSpace: getComputedStyle(delivery).paddingBottom,
                overflow: document.documentElement.scrollWidth > innerWidth,
                fullMap: Math.abs(map.width - innerWidth) < 2,
            };
        });
        if (!layout.hash || !layout.headingVisible || !layout.sameBackground || layout.bottomSpace !== '32px' || layout.overflow || !layout.fullMap) throw Error(JSON.stringify({width, layout}));
        results.push('Pickup link, anchor, shared background, spacing and full-width map: ' + width);
        if (width === 1440) {
            await page.locator('#delivery').scrollIntoViewIfNeeded();
            await page.screenshot({path: 'var/delivery-location-desktop.png'});
        }
    }
    const context = await page.context().browser().newContext({javaScriptEnabled: false});
    const noJs = await context.newPage();
    await noJs.goto('http://localhost:8090/');
    await noJs.locator('.delivery__location-link').click();
    if (!noJs.url().endsWith('#location')) throw Error('No-JS anchor');
    await context.close();
    if (errors.length) throw Error(errors.join('\n'));
    results.push('Anchor works without JS; no JS errors');
    return results;
}
