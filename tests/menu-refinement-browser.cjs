async page => {
 const errors=[];
 page.on('pageerror', e=>errors.push(e.message));
 await page.evaluate(()=>document.fonts.ready);
 const checks=[];
 for(const width of [1440,1024,1023,768,375,320]){
  await page.setViewportSize({width,height:900});
  for(const button of await page.locator('[data-catalog-toggle]').all()){
   if(await button.getAttribute('aria-expanded')!=='true') await button.click();
   await page.waitForTimeout(750);
   const geometry=await page.locator('[data-catalog-covers]').evaluate(c=>{
    const rect=c.getBoundingClientRect();
    const labels=[...c.querySelectorAll('button')].map(b=>{const r=b.getBoundingClientRect(), l=b.querySelector('.menu__category-label').getBoundingClientRect();return {left:l.left-r.left,right:r.right-l.right,bottom:r.bottom-l.bottom,top:l.top-r.top};});
    return {width:rect.width,overflow:document.documentElement.scrollWidth>innerWidth,labels};
   });
   if(geometry.width>1020.5||geometry.overflow||geometry.labels.some(l=>l.left<15||l.right<15||l.bottom<15||l.top<15)) throw Error(JSON.stringify({width,geometry}));
   const details=page.locator('[data-catalog-category]:visible [data-product-details]').first();
   const more=details.locator('[data-product-more]');
   if(width<1024){
    if(!await more.isVisible()||await details.evaluate(d=>d.open)) throw Error('Compact details initial state '+width);
    await more.click();
    if(!await details.evaluate(d=>d.open)) throw Error('Compact details did not open');
    await more.click();
   }else if(!await more.isHidden()||!await details.evaluate(d=>d.open)) throw Error('Desktop details state');
  }
  checks.push(width);
 }
 await page.setViewportSize({width:375,height:900});
 const first=page.locator('[data-catalog-toggle]').first();
 if(await first.getAttribute('aria-expanded')!=='true') await first.click();
 const summary=page.locator('#coffee [data-product-more]').first();
 await summary.click();
 await summary.focus();
 await page.setViewportSize({width:1440,height:900});
 await page.waitForTimeout(750);
 if(!await page.locator('#coffee [data-product-focus]').first().evaluate(n=>n===document.activeElement)) throw Error('Resize focus');
 await page.locator('[data-catalog-covers]').screenshot({path:'var/video-analysis/catalog-1020-desktop.png'});
 await page.setViewportSize({width:375,height:900});
 if(!await page.locator('#coffee [data-product-details]').first().evaluate(n=>n.open)) throw Error('Compact expansion lost');
 await page.waitForTimeout(750);
 await page.locator('[data-catalog]').screenshot({path:'var/video-analysis/catalog-1020-mobile.png'});
 if(errors.length) throw Error(errors.join('\n'));
 return {passed:true,widths:checks,checks:'All category labels inset, max width 1020, no overflow, compact disclosure, desktop full descriptions, resize focus and state'};
}
