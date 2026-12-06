async page => {
    const base = new URL(page.url()).origin;
    const failures = [];
    page.on('pageerror', error => failures.push(error.message));
    page.on('response', response => { if (response.status() >= 400) failures.push(response.url()); });
    await page.goto(base + '/admin/updates');
    await page.getByRole('heading', {name: 'Журнал миграций', exact: true}).waitFor();
    for (const width of [320, 768, 1440]) {
        await page.setViewportSize({width, height: 1000});
        if (await page.locator('h1').count() !== 1) throw new Error('Heading count');
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw new Error('Horizontal overflow at ' + width);
    }
    const disclosure = page.locator('details > summary').first();
    if (await disclosure.count()) {
        await disclosure.focus();
        await page.keyboard.press('Enter');
        if (!await disclosure.evaluate(element => element.parentElement.open && element.matches(':focus-visible'))) throw new Error('Keyboard disclosure/focus');
        await page.keyboard.press('Enter');
    }
    const context = await page.context().browser().newContext({javaScriptEnabled: false});
    const noJs = await context.newPage();
    await context.addCookies(await page.context().cookies());
    await noJs.goto(base + '/admin/updates');
    if (!await noJs.getByRole('heading', {name: 'Журнал миграций', exact: true}).isVisible()) throw new Error('No-JS history');
    await noJs.getByRole('link', {name: 'Резервные копии', exact: true}).click();
    if (!await noJs.getByRole('heading', {name: 'Перед обновлением базы', exact: true}).isVisible()) throw new Error('Migration backups');
    await context.close();
    if (failures.length) throw new Error(failures.join('\n'));
    return 'PASS: history, no-JS, migration backups, widths 320/768/1440, headings and resources';
}
