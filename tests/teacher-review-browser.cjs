async page => {
    const base = new URL(page.url()).origin;
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => { if (response.url().startsWith(base) && response.status() >= 400) errors.push(response.status() + ' ' + response.url()); });
    await page.setViewportSize({width:1440,height:1000});
    await page.goto(base + '/admin/login');
    if (await page.getByLabel('Логин',{exact:true}).count()) {
        await page.getByLabel('Логин',{exact:true}).fill('ordertest');
        await page.getByLabel('Пароль',{exact:true}).fill('QA-orders-L9!temporary-G7!only');
        await page.getByRole('button',{name:'Войти',exact:true}).click();
    }
    for (const route of ['/admin','/admin/edit?section=contacts','/admin/edit?section=products','/admin/smtp','/admin/updates']) {
        await page.goto(base + route);
        const top = page.getByRole('navigation',{name:'Быстрая навигация'});
        if (!await top.getByRole('link',{name:'Приём заказов',exact:true}).isVisible()) throw new Error('Hidden reception at ' + route);
    }
    await page.goto(base + '/admin/edit?section=hours');
    await page.getByRole('navigation',{name:'Подразделы'}).getByRole('link',{name:'Приём заказов',exact:true}).click();
    if (new URL(page.url()).searchParams.get('section') !== 'orders') throw new Error('Wrong reception target');
    if (await page.locator('.admin__sidebar [aria-current=page]').count() !== 1) throw new Error('Duplicate active sidebar group');
    const inputs = page.locator('form.admin__form--fields');
    const values = await inputs.locator('input,textarea,select').evaluateAll(nodes => Object.fromEntries(nodes.filter(n => n.name && n.name !== 'csrf').map(n => [n.name,n.type==='checkbox'?n.checked:n.value])));
    await inputs.locator('[name=cutoff]').fill('15');
    await inputs.getByRole('button',{name:'Сохранить',exact:true}).click();
    if (await page.locator('[name=cutoff]').inputValue() !== '15') throw new Error('Cutoff save failed');
    for (const name of ['minimum','horizon','enabled','local_demo','company','inn','privacy_email']) {
        const input=page.locator('[name='+name+']');
        const value=await input.evaluate(n=>n.type==='checkbox'?n.checked:n.value);
        if (value!==values[name]) throw new Error('Unrelated reception value reset: '+name);
    }
    await page.locator('[name=cutoff]').fill(String(values.cutoff));
    await page.getByRole('button',{name:'Сохранить',exact:true}).click();
    if (!(await page.locator('.admin__schedule-summary').innerText()).includes('UTC+05:00')) throw new Error('Missing time zone');
    await page.goto(base + '/admin/updates');
    const service = await page.getByRole('list',{name:'Управление сайтом'}).getByRole('link').allTextContents();
    if (service.indexOf('Резервные копии') !== service.indexOf('Обновления')+1) throw new Error('Service navigation order');
    for (const width of [320,375,768,1440]) {
        await page.setViewportSize({width,height:1000});
        if (await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth)) throw new Error('Journal overflow '+width);
    }
    await page.screenshot({path:'tmp/teacher-implementation/journal-desktop.png',fullPage:true});
    const summary=page.locator('.admin__migration-details summary').first();
    if(await summary.count()) { await summary.focus(); await page.keyboard.press('Enter'); if(!await summary.evaluate(n=>n.parentElement.open && n.matches(':focus-visible'))) throw new Error('Disclosure keyboard'); }
    const noJsContext=await page.context().browser().newContext({javaScriptEnabled:false});
    await noJsContext.addCookies(await page.context().cookies());
    const noJs=await noJsContext.newPage();
    await noJs.goto(base+'/admin/edit?section=hours');
    await noJs.getByRole('navigation',{name:'Подразделы'}).getByRole('link',{name:'Приём заказов',exact:true}).click();
    if(!await noJs.locator('[name=cutoff]').isVisible()) throw new Error('No-JS reception');
    await noJsContext.close();
    await page.goto(base+'/');
    await page.locator('[data-order-open]').first().click();
    if(!await page.locator('[data-order-empty]').isVisible()) throw new Error('Empty cart');
    await page.keyboard.press('Escape');
    await page.locator('[data-order-add=americano]').click();
    await page.locator('[data-order-add=cappuccino]').click();
    await page.locator('[data-order-open]').first().click();
    await page.locator('[data-order-increase=americano]').click();
    if((await page.locator('[data-order-row=americano] [data-order-line-total]').innerText()).replace(/\s/g,'')!=='380₽') throw new Error('Line total');
    await page.getByLabel('Доставка',{exact:true}).check();
    if(!(await page.locator('[data-order-summary]').innerText()).includes('200')) throw new Error('Delivery tariff');
    for(let i=0;i<3;i++) await page.locator('[data-order-increase=americano]').click();
    if((await page.locator('[data-order-row=americano] [data-order-line-total]').innerText()).replace(/\s/g,'')!=='950₽') throw new Error('Quantity total');
    for(const width of [320,375,768,1440]) {
        await page.setViewportSize({width,height:1000});
        const cart=page.locator('[data-order-drawer]');
        if(await cart.evaluate(n=>n.scrollWidth>n.clientWidth)) throw new Error('Cart overflow '+width);
        const button=await page.locator('[data-order-increase=americano]').boundingBox();
        if(button.width<44 || button.height<44) throw new Error('Small quantity target');
        await page.screenshot({path:'tmp/teacher-implementation/cart-'+width+'.png'});
    }
    await page.locator('[data-order-remove=americano]').click();
    if(await page.locator('[data-order-row=americano]').isVisible()) throw new Error('Removal');
    await page.keyboard.press('Escape');
    if(!await page.locator('[data-order-open]').first().evaluate(n=>n===document.activeElement)) throw new Error('Focus return');
    await page.locator('[data-order-open]').first().click();
    await page.getByRole('button',{name:'Оформить заказ',exact:true}).click();
    if(new URL(page.url()).pathname!=='/checkout' || !(await page.locator('main').innerText()).includes('Капучино')) throw new Error('Checkout handoff');
    if(errors.length) throw new Error(errors.join('\n'));
    return 'PASS: persistent navigation, cutoff save without reset, timezone, journal, no-JS, cart amounts and delivery, 320/375/768/1440, keyboard and checkout';
}
