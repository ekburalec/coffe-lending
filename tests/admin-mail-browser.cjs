async page => {
    const base = new URL(page.url()).origin;
    await page.goto(base + '/admin/smtp');
    const failures = [];
    page.on('pageerror', error => failures.push(error.message));
    if (await page.locator('aside a[aria-current="page"]').innerText() !== 'Почта') throw new Error('Sidebar');
    if (await page.locator('header a[href="/admin/smtp"]').count()) throw new Error('Duplicate top navigation');
    const expected = {mailpit: ['127.0.0.1', '1025', 'none'], yandex: ['smtp.yandex.ru', '465', 'tls'], gmail: ['smtp.gmail.com', '465', 'tls']};
    for (const [key, values] of Object.entries(expected)) {
        await page.locator('#preset').selectOption(key);
        const actual = await Promise.all(['#smtp-host', '#smtp-port', '#security'].map(selector => page.locator(selector).inputValue()));
        if (JSON.stringify(actual) !== JSON.stringify(values)) throw new Error('Preset ' + key);
        if (!await page.locator('[data-mail-hint="' + key + '"]').isVisible()) throw new Error('Preset hint');
    }
    await page.locator('#preset').selectOption('custom');
    if (await page.locator('#smtp-host').inputValue() !== 'smtp.gmail.com') throw new Error('Custom reset');
    for (const width of [320, 768, 1440]) {
        await page.setViewportSize({width, height: 1000});
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw new Error('Overflow ' + width);
    }
    const structure = await page.evaluate(() => {
        const ids = [...document.querySelectorAll('[id]')].map(el => el.id);
        return document.querySelectorAll('h1').length === 1 && new Set(ids).size === ids.length && [...document.querySelectorAll('input:not([type="hidden"]),select')].every(el => el.labels.length);
    });
    if (!structure) throw new Error('Labels/headings/ids');
    await page.screenshot({path: 'var/mail-desktop-qa.png', fullPage: true});
    await page.setViewportSize({width: 320, height: 900});
    await page.screenshot({path: 'var/mail-mobile-qa.png', fullPage: true});
    if (failures.length) throw new Error(failures.join('; '));
    return 'PASS: mail presets, hints, sidebar, labels, 320/768/1440 layouts';
}
