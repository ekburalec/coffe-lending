async page => {
    const base = new URL(page.url()).origin;
    const context = await page.context().browser().newContext({viewport: {width: 1430, height: 1563}});
    const guest = await context.newPage();
    const errors = [];
    guest.on('pageerror', error => errors.push(error.message));
    try {
        await guest.goto(base + '/');
        await guest.locator('[data-order-add="americano"]').click({clickCount: 2});
        await guest.locator('[data-order-open]').first().click();
        await guest.locator('#courier').check();
        await Promise.all([
            guest.waitForURL(base + '/checkout'),
            guest.getByRole('button', {name: 'Оформить заказ', exact: true}).click()
        ]);
        await guest.locator('#checkout-details').waitFor();
        await guest.evaluate(() => document.fonts.ready);
        if (await guest.locator('#checkout-cart details').getAttribute('open') !== null) throw new Error('Cart editor must start collapsed');
        const names = ['first_name','last_name','phone','email','street','house','apartment','entrance','floor','intercom','comment'];
        for (const name of names) if (!await guest.locator(`[name="${name}"]`).isVisible()) throw new Error('Missing customer field: ' + name);
        const geometry = await guest.evaluate(() => {
            const rect = name => document.querySelector(`[name="${name}"]`).getBoundingClientRect();
            const first = rect('first_name'), last = rect('last_name'), phone = rect('phone'), email = rect('email');
            const street = rect('street'), comment = rect('comment');
            return {main: document.querySelector('main').getBoundingClientRect().width, width:first.width, height:first.height, gap:last.left-first.right, aligned:Math.abs(first.top-last.top)<1 && Math.abs(phone.top-email.top)<1, street:street.width,comment:comment.width,columns:getComputedStyle(document.querySelector('.checkout__fields')).gridTemplateColumns.split(' ').length};
        });
        if (Math.abs(geometry.main - 800)>1 || Math.abs(geometry.width-360)>1 || Math.abs(geometry.gap-16)>1 || geometry.height<52 || geometry.height>57 || !geometry.aligned || Math.abs(geometry.street-736)>1 || Math.abs(geometry.comment-736)>1 || geometry.columns!==2) throw new Error('Desktop reference mismatch: '+JSON.stringify(geometry));
        await guest.screenshot({path:'var/checkout-reference-20261206/checkout-desktop.png',fullPage:true});
        for (const width of [320,375,768]) {
            await guest.setViewportSize({width,height:900});
            if (await guest.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw new Error('Checkout overflow at '+width);
            if (width<640 && await guest.evaluate(() => getComputedStyle(document.querySelector('.checkout__fields')).gridTemplateColumns.split(' ').length)!==1) throw new Error('Mobile fields need one column');
        }
        await guest.setViewportSize({width:320,height:900});
        await guest.screenshot({path:'var/checkout-reference-20261206/checkout-mobile.png',fullPage:true});
        if (errors.length) throw new Error(errors.join('\n'));
        return 'PASS: cart-to-checkout delivery, all reference fields, desktop geometry, collapsed cart and mobile 320/375/768; no order placed';
    } finally { await context.close(); }
}
