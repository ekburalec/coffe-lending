async page => {
    const base = new URL(page.url()).origin;
    const errors = [];
    async function create(javaScriptEnabled) {
        const context = await page.context().browser().newContext({javaScriptEnabled});
        const guest = await context.newPage();
        guest.on('pageerror', error => errors.push(error.message));
        await guest.goto(base + '/checkout');
        await guest.locator('#qty-americano').fill('2');
        await guest.getByRole('button', {name: 'Пересчитать состав'}).click();
        await guest.getByLabel('Имя', {exact: true}).fill('Отмена клиентом');
        await guest.getByLabel('Телефон', {exact: true}).fill('+79001234567');
        await guest.locator('#consent').check();
        await guest.getByRole('button', {name: 'Оформить заказ', exact: true}).click();
        await guest.waitForURL(base + '/order-success');
        return {context, guest};
    }
    const {context, guest} = await create(true);
    const open = guest.getByRole('button', {name: 'Отменить заказ', exact: true});
    const dialog = guest.getByRole('dialog');
    if (!await open.evaluate(el => Boolean(el.compareDocumentPosition(document.querySelector('.checkout__actions > a')) & Node.DOCUMENT_POSITION_FOLLOWING))) throw new Error('Cancel must precede return');
    await open.focus(); await guest.keyboard.press('Enter');
    if (!await dialog.isVisible()) throw new Error('Keyboard dialog open');
    await dialog.getByRole('button', {name: 'Подтвердить отмену'}).click();
    if (!await dialog.getByLabel('Причина отмены').evaluate(el => !el.validity.valid)) throw new Error('Empty reason accepted');
    await dialog.getByLabel('Причина отмены').fill('Заказ оформлен ошибочно');
    await dialog.getByRole('button', {name: 'Не отменять'}).click();
    if (!await open.evaluate(el => el === document.activeElement)) throw new Error('Focus did not return');
    await open.click(); await guest.keyboard.press('Escape');
    if (await dialog.isVisible()) throw new Error('Escape did not close');
    await open.click();
    await guest.setViewportSize({width: 320, height: 900});
    const box = await dialog.boundingBox();
    if (box.x < 0 || box.x + box.width > 320) throw new Error('Dialog overflow');
    await Promise.all([
        guest.waitForNavigation(),
        dialog.getByRole('button', {name: 'Подтвердить отмену'}).click()
    ]);
    if (!(await guest.locator('h1').innerText()).includes('отменён') || !(await guest.getByRole('status').innerText()).includes('Отменён')) throw new Error('Cancellation result missing');
    if (!await guest.locator('#order-summary').isVisible() || await guest.locator('[data-customer-cancel-open]').count()) throw new Error('Receipt or repeat cancellation');
    await guest.reload();
    if (await guest.locator('[data-customer-cancel-open]').count()) throw new Error('Reload restored cancel');
    await guest.screenshot({path: 'var/customer-cancelled-qa.png', fullPage: true});
    await context.close();
    const plain = await create(false);
    const details = plain.guest.locator('[data-customer-cancel-fallback]');
    await details.locator('summary').click();
    await details.getByLabel('Причина отмены').fill('Отмена без JavaScript');
    await details.getByRole('button', {name: 'Подтвердить отмену'}).click();
    if (!(await plain.guest.getByRole('status').innerText()).includes('Отменён')) throw new Error('No-JS cancellation failed');
    await plain.context.close();
    const active = await create(true);
    const activeId = await active.guest.locator('[name="order_id"]').first().inputValue();
    await active.guest.getByRole('button', {name: 'Отменить заказ', exact: true}).click();
    await active.guest.getByRole('dialog').getByLabel('Причина отмены').fill('Отмена со старой страницы');
    const managerContext = await page.context().browser().newContext();
    const manager = await managerContext.newPage();
    await manager.goto(base + '/admin/login');
    await manager.getByLabel('Логин', {exact: true}).fill('ordertest');
    await manager.getByLabel('Пароль', {exact: true}).fill('QA-orders-L9!temporary-G7!only');
    await manager.getByRole('button', {name: 'Войти', exact: true}).click();
    await manager.goto(base + '/admin/orders?id=' + activeId);
    const csrf = await manager.locator('[name="csrf"]').first().inputValue();
    const moved = await manager.request.post(base + '/admin/orders/move', {form: {csrf, id: activeId, version: '1', status: 'contacted'}});
    if (!moved.ok() || (await moved.json()).version !== 2) throw new Error('Manager did not start work');
    await Promise.all([
        active.guest.waitForNavigation(),
        active.guest.getByRole('dialog').getByRole('button', {name: 'Подтвердить отмену'}).click()
    ]);
    if (!(await active.guest.getByRole('alert').innerText()).includes('Заказ уже изменён')) throw new Error('Stale cancellation not explained');
    if (!await active.guest.locator('a[href^="tel:"]').isVisible() || await active.guest.locator('[data-customer-cancel-open]').count()) throw new Error('Contact fallback missing');
    if (!(await active.guest.locator('main').innerText()).includes('Для отмены свяжитесь с кофейней')) throw new Error('Contact instructions missing');
    await manager.reload();
    if (!(await manager.locator('main').innerText()).includes('Связались с клиентом')) throw new Error('Customer overwrote manager status');
    await active.context.close();
    await managerContext.close();
    if (errors.length) throw new Error(errors.join('\n'));
    return 'PASS: new-only cancellation, reason/dialog/keyboard, mobile, receipt/reload/no-JS, manager conflict and phone fallback';
}
