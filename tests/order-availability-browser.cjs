async page => {
    const context = await page.context().browser().newContext();
    const guest = await context.newPage();
    const base = new URL(page.url()).origin;
    const errors = [];
    guest.on('pageerror', error => errors.push(error.message));
    let state = {available: false, message: 'Приём заказов сейчас закрыт.', refresh_after: 250};
    let fail = false;
    await guest.route('**/orders/availability', route => fail
        ? route.fulfill({status: 503, body: 'Unavailable'})
        : route.fulfill({contentType: 'application/json', body: JSON.stringify(state)}));
    await guest.goto(base + '/');
    await guest.waitForFunction(() => document.querySelector('[data-order-preview]').dataset.orderAvailable === '0');
    if (await guest.locator('[data-order-add]:visible').count()) throw new Error('Plus visible while closed');
    state = {available: true, message: '', refresh_after: 250};
    await guest.waitForFunction(() => document.querySelector('[data-order-preview]').dataset.orderAvailable === '1');
    const add = guest.locator('[data-order-add="cappuccino"]');
    await add.click();
    if (await guest.locator('[data-order-counter]').first().innerText() !== '1') throw new Error('Reopened add failed');
    await add.focus();
    state = {available: false, message: 'Приём заказов сейчас закрыт.', refresh_after: 250};
    await guest.waitForFunction(() => document.querySelector('[data-order-preview]').dataset.orderAvailable === '0');
    if (await guest.locator('[data-order-add]:visible').count()) throw new Error('Plus still visible after closing');
    if (!await guest.locator('[data-product="cappuccino"] [data-product-focus]').evaluate(el => el === document.activeElement)) throw new Error('Focus lost after hiding');
    state = {available: true, message: '', refresh_after: 250};
    await guest.waitForFunction(() => document.querySelector('[data-order-preview]').dataset.orderAvailable === '1');
    fail = true;
    await guest.waitForFunction(() => document.querySelector('[data-order-preview]').dataset.orderAvailable === '0');
    if (!(await guest.locator('[data-order-availability-message]').innerText()).includes('Повторяем проверку')) throw new Error('Missing retry feedback');
    fail = false;
    await guest.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
    await guest.waitForFunction(() => document.querySelector('[data-order-preview]').dataset.orderAvailable === '1');
    if (await guest.locator('[data-order-counter]').first().innerText() !== '1') throw new Error('Closing cleared cart');
    if (errors.length) throw new Error(errors.join('\n'));
    await context.close();
    return 'PASS: closed/open/closed/reopen without reload, cart retained, focus moved, failed check and recovery';
}
