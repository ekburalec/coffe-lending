async page => {
    const base = new URL(page.url()).origin;
    const context = await page.context().browser().newContext();
    const guest = await context.newPage();
    const errors = [];
    guest.on('pageerror', error => errors.push(error.message));
    await guest.goto(base + '/');
    await guest.locator('[data-order-add="cappuccino"]').click();
    await guest.locator('[data-order-open]').first().click();
    await Promise.all([
        guest.waitForURL(base + '/checkout'),
        guest.getByRole('button', {name: 'Оформить заказ', exact: true}).click()
    ]);
    await guest.getByLabel('Имя', {exact: true}).fill('Проверка корзины');
    await guest.getByLabel('Телефон', {exact: true}).fill('+79001234567');
    await guest.locator('#consent').check();
    await Promise.all([
        guest.waitForURL(base + '/order-success'),
        guest.getByRole('button', {name: 'Оформить заказ', exact: true}).click()
    ]);
    if (await guest.locator('form[action="/checkout"],input[name="first_name"]').count()) throw new Error('Checkout form must disappear');
    if (!(await guest.getByRole('status').innerText()).includes('В обработке')) throw new Error('Status missing');
    const summary = await guest.locator('#order-summary').innerText();
    if (!summary.includes('Капучино') || !summary.includes('270') || !summary.includes('Самовывоз')) throw new Error('Incomplete receipt');
    for (const width of [320, 768, 1440]) {
        await guest.setViewportSize({width, height: 1000});
        if (await guest.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw new Error('Receipt overflow ' + width);
    }
    await guest.screenshot({path: 'var/order-receipt-qa.png', fullPage: true});
    await guest.getByRole('link', {name: 'Вернуться в кофейню'}).click();
    if (new URL(guest.url()).pathname !== '/') throw new Error('Return failed');
    if (await guest.locator('[data-order-counter]').first().innerText() !== '0') throw new Error('Cart not cleared');
    if (errors.length) throw new Error(errors.join('\n'));
    await context.close();
    return 'PASS: both checkout buttons, landing/cart to receipt, form hidden, summary/status, mobile and return';
}
