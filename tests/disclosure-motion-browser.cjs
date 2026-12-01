async page => {
    const base = new URL(page.url()).origin;
    await page.emulateMedia({reducedMotion: 'no-preference'});
    await page.setViewportSize({width: 375, height: 900});
    await page.goto(base + '/', {waitUntil: 'domcontentloaded'});
    await page.evaluate(() => document.fonts.ready);
    await page.waitForFunction(() => !document.querySelector('[data-navigation-toggle]').hidden);
    const result = await page.evaluate(async () => {
        const nav = document.querySelector('[data-navigation]');
        const toggle = document.querySelector('[data-navigation-toggle]');
        const header = document.querySelector('[data-site-header]');
        const main = document.querySelector('main');
        const observe = async (target, action, read) => {
            const before = read();
            action();
            const frames = [read()];
            const start = performance.now();
            do {
                await new Promise(requestAnimationFrame);
                frames.push(read());
                if (performance.now() - start > 2000) throw new Error('Transition did not finish');
            } while (target.getAnimations({subtree: true}).length || frames.length < 3);
            await new Promise(requestAnimationFrame);
            frames.push(read());
            return {before, frames};
        };
        const readNav = () => ({height: nav.getBoundingClientRect().height, header: header.getBoundingClientRect().height, main: main.getBoundingClientRect().y, scroll: scrollY, toggle: toggle.getBoundingClientRect().y});
        const tests = [];
        for (const top of [0, 600]) {
            scrollTo({top, behavior: 'instant'});
            for (const action of ['open', 'close']) {
                const sample = await observe(nav, () => toggle.click(), readNav);
                if (sample.frames.some(frame => Math.abs(frame.main - sample.before.main) > 1 || Math.abs(frame.scroll - sample.before.scroll) > 1 || Math.abs(frame.toggle - sample.before.toggle) > 1)) throw new Error(`Page/header controls jumped while ${action} at ${top}`);
                const heights = sample.frames.map(frame => frame.height);
                const end = heights.at(-1);
                if (!heights.some(height => height > 2 && height < Math.max(sample.before.height, end) - 2)) throw new Error('Menu has no intermediate heights');
                if (Math.abs(sample.frames[0].header - sample.before.header) > 1) throw new Error('Menu first-frame gap');
                tests.push({top, action, pageShift: Math.max(...sample.frames.map(frame => Math.abs(frame.main - sample.before.main))), frames: sample.frames.length});
            }
        }
        return tests;
    });
    await page.locator('[data-faq-item]').first().scrollIntoViewIfNeeded();
    const faq = await page.evaluate(async () => {
        const item = document.querySelector('[data-faq-item]');
        const summary = item.querySelector('summary');
        const content = item.querySelector('[data-faq-content]');
        if (!content) throw new Error('FAQ response has no clipping boundary');
        const read = () => ({height: item.getBoundingClientRect().height, content: item.open ? content.getBoundingClientRect().height : 0, top: summary.getBoundingClientRect().y});
        const results = [];
        for (const action of ['open', 'close']) {
            const before = read();
            summary.click();
            const frames = [read()];
            const start = performance.now();
            do {
                await new Promise(requestAnimationFrame);
                frames.push(read());
                if (performance.now() - start > 2000) throw new Error('FAQ transition did not finish');
            } while (item.getAnimations({subtree: true}).length || frames.length < 3);
            await new Promise(requestAnimationFrame);
            frames.push(read());
            const end = read();
            if (Math.abs(frames[0].height - before.height) > 1) throw new Error('FAQ first-frame jump');
            if (action === 'open' && frames[0].content > 1) throw new Error('FAQ text appears before reveal');
            if (!frames.some(frame => frame.height > Math.min(before.height, end.height) + 2 && frame.height < Math.max(before.height, end.height) - 2)) throw new Error('FAQ has no intermediate heights');
            const sign = action === 'open' ? 1 : -1;
            for (let i = 1; i < frames.length; i++) {
                if ((frames[i].height - frames[i - 1].height) * sign < -1) throw new Error('FAQ height reverses/flashes at completion');
            }
            results.push({action, initial: before.height, final: end.height, frames: frames.length});
        }
        return results;
    });
    await page.setViewportSize({width: 320, height: 360});
    await page.locator('[data-navigation-toggle]').click();
    await page.waitForFunction(() => !document.querySelector('[data-navigation]').getAnimations().length);
    const mainBefore = await page.locator('main').evaluate(node => node.getBoundingClientRect().y);
    await page.locator('[data-navigation] a').last().focus();
    await page.keyboard.press('Escape');
    if (Math.abs(await page.locator('main').evaluate(node => node.getBoundingClientRect().y) - mainBefore) > 1) throw new Error('Low-height header scroll changes reserved space');
    if (!await page.locator('[data-navigation-toggle]').evaluate(node => node === document.activeElement)) throw new Error('Escape focus return');
    for (const width of [320, 375, 768, 959, 960, 1440]) {
        await page.setViewportSize({width, height: 900});
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw new Error('Overflow ' + width);
    }
    await page.setViewportSize({width: 320, height: 900});
    await page.locator('[data-navigation-toggle]').click();
    await page.waitForFunction(() => !document.querySelector('[data-navigation]').getAnimations().length);
    await page.screenshot({path: 'var/video-analysis/navigation-motion-mobile.png'});
    return {pass: true, navigation: result, faq};
}
