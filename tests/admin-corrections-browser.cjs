async page => {
    const base = new URL(page.url()).origin;
    await page.goto(base + '/admin/login');
    if (await page.getByLabel('Логин', {exact: true}).count()) {
        await page.getByLabel('Логин', {exact: true}).fill('ordertest');
        await page.getByLabel('Пароль', {exact: true}).fill('QA-orders-L9!temporary-G7!only');
        await page.getByRole('button', {name: 'Войти', exact: true}).click();
    }
    await page.goto(base + '/admin');
    if (await page.locator('.admin__overview').count()) throw new Error('Duplicate dashboard sections');
    const top = page.getByRole('navigation', {name: 'Быстрая навигация'});
    for (const name of ['Главная', 'Визуальный редактор', 'Заказы']) if (!await top.getByRole('link', {name: new RegExp(name)}).count()) throw new Error('Missing top link ' + name);
    await page.goto(base + '/admin/orders?board=1&receiving=pickup');
    if (await page.locator('.admin__sidebar').count()) throw new Error('Orders sidebar still present');
    for (const width of [320, 375, 768, 1440, 1920]) {
        await page.setViewportSize({width, height: 1000});
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw new Error('Overflow ' + width);
    }
    const workspace = await page.locator('.admin__workspace').boundingBox();
    if (workspace.width < 1850) throw new Error('Orders not full width');
    for (const name of ['Приём заказов', 'Почта заказов']) if (!await page.getByRole('navigation', {name: 'Быстрая навигация'}).getByRole('link', {name, exact: true}).count()) throw new Error('Missing orders top link');
    // Poll quickly for this test while retaining the production 30s interval.
    await page.addInitScript(() => { const original = window.setInterval; window.setInterval = (fn, ms, ...args) => original(fn, ms === 30000 ? 400 : ms, ...args); });
    await page.reload();
    const guestContext = await page.context().browser().newContext();
    const guest = await guestContext.newPage();
    await guest.goto(base + '/');
    if (await guest.locator('#merch').count() || await guest.locator('.menu__footer').count()) throw new Error('Removed merch/footer still visible');
    if (await guest.locator('.brand').first().evaluate(el => getComputedStyle(el).cursor) !== 'pointer') throw new Error('Logo cursor');
    await guest.locator('[data-order-add=americano]').click();
    await guest.locator('[data-order-open]').first().click();
    await guest.getByRole('button', {name: 'Оформить заказ', exact: true}).click();
    await guest.getByText('Изменить состав, пожелания или получение', {exact: true}).click();
    await guest.locator('#receiving').selectOption('delivery');
    await guest.getByRole('button', {name: 'Пересчитать состав'}).click();
    await guest.setViewportSize({width: 1000, height: 1000});
    const house = await guest.locator('#checkout-house').boundingBox();
    const apartment = await guest.locator('#checkout-apartment').boundingBox();
    if (Math.abs(house.y - apartment.y) > 1) throw new Error('Address fields misaligned');
    await guest.getByLabel('Имя', {exact: true}).fill('Проверка обновления');
    await guest.getByLabel('Телефон', {exact: true}).fill('+79001234567');
    await guest.locator('#checkout-street').fill('Ленина');
    await guest.locator('#checkout-house').fill('1');
    await guest.locator('#consent').check();
    await guest.getByRole('button', {name: 'Оформить заказ', exact: true}).click();
    const id = Number((await guest.locator('h1').innerText()).match(/VP-([0-9]+)/)[1]);
    await page.bringToFront();
    // The new order is delivery, so choose the matching board and create another while it is open.
    await page.goto(base + '/admin/orders?board=1&receiving=delivery');
    await guest.goto(base + '/checkout');
    await guest.locator('#qty-americano').fill('1');
    await guest.getByRole('button', {name: 'Пересчитать состав'}).click();
    await guest.getByLabel('Имя', {exact: true}).fill('Автообновление');
    await guest.getByLabel('Телефон', {exact: true}).fill('+79001234567');
    if (await guest.locator('#checkout-street').count()) { await guest.locator('#checkout-street').fill('Ленина'); await guest.locator('#checkout-house').fill('2'); }
    await guest.locator('#consent').check();
    await guest.getByRole('button', {name: 'Оформить заказ', exact: true}).click();
    const latest = Number((await guest.locator('h1').innerText()).match(/VP-([0-9]+)/)[1]);
    await page.bringToFront();
    await page.waitForFunction(id => !!document.querySelector(`[data-order-card="${id}"]`), latest, {timeout: 10000});
    if (!(await page.title()).match(/^\([0-9]+\)/)) throw new Error('No title counter');
    if (!Number(await page.locator('[data-orders-badge]').innerText())) throw new Error('No navigation counter');
    await page.goto(base + '/admin/orders?id=' + id);
    await page.getByRole('button', {name: 'Отменить заказ', exact: true}).click();
    const dialog = page.getByRole('dialog');
    if (!await dialog.isVisible()) throw new Error('Cancellation dialog missing');
    await dialog.getByLabel('Причина отмены').fill('Клиент передумал');
    await dialog.getByRole('button', {name: 'Подтвердить отмену'}).click();
    if (!(await page.locator('main').innerText()).includes('Клиент передумал')) throw new Error('Cancellation reason missing');
    await page.screenshot({path: 'var/admin-corrections-card.png', fullPage: true});
    await guestContext.close();
    return 'PASS: top navigation, dashboard, full width, mobile, merch, checkout, aligned address, live board/title/badge, cancellation dialog';
}
