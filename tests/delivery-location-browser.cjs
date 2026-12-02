async page => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const base = new URL(page.url()).origin;
    for (const width of [1440, 768, 320]) {
        await page.setViewportSize({width, height: 900});
        await page.goto(base + '/');
        if (await page.locator('#delivery, a[href="#delivery"], iframe').count()) throw Error('Removed delivery section or external map remains');
        const link = page.locator('#space a[href="#location"]');
        await link.click();
        await page.locator('.location__map').evaluate(image => image.decode());
        const layout = await page.evaluate(() => {
            const map = document.querySelector('.location__map');
            const reviews = document.querySelector('#reviews');
            const location = document.querySelector('#location');
            return {overflow: document.documentElement.scrollWidth > innerWidth,
                localImage: new URL(map.src).origin === window.location.origin,
                reviewsFirst: !!(reviews.compareDocumentPosition(location) & Node.DOCUMENT_POSITION_FOLLOWING),
                hash: window.location.hash === '#location'};
        });
        if (layout.overflow || !layout.localImage || !layout.reviewsFirst || !layout.hash) throw Error(JSON.stringify({width, layout}));
    }
    const context = await page.context().browser().newContext({javaScriptEnabled: false});
    try {
        const noJs = await context.newPage();
        await noJs.goto(base + '/');
        await noJs.locator('#space a[href="#location"]').click();
        if (!noJs.url().endsWith('#location')) throw Error('No-JS anchor');
    } finally { await context.close(); }
    if (errors.length) throw Error(errors.join('\n'));
    return 'PASS: local map, reviews order, removed delivery section, responsive layout and no-JS anchor';
}
