async page => {
 const results=[];
 await page.emulateMedia({reducedMotion:'no-preference'});
 await page.setViewportSize({width:1440,height:1000});
 await page.goto('http://localhost:8080/#menu',{waitUntil:'domcontentloaded'});
 await page.evaluate(()=>document.fonts.ready);
 const motion=await page.locator('[data-catalog-covers]').evaluate(async covers=>{
  const tea=covers.querySelector('[aria-controls="catalog-panel-tea"]');
  const coffee=covers.querySelector('[aria-controls="catalog-panel-coffee"]');
  const angle=b=>{const m=new DOMMatrix(getComputedStyle(b.querySelector('.menu__category-label')).transform);return Math.atan2(m.b,m.a)*180/Math.PI;};
  const width=b=>b.getBoundingClientRect().width;
  const before={tea:angle(tea),coffee:angle(coffee),width:width(tea)};
  tea.click();
  const frames=[];
  const start=performance.now();
  do{await new Promise(requestAnimationFrame);frames.push({tea:angle(tea),coffee:angle(coffee),width:width(tea)});}while(performance.now()-start<800);
  return {before,frames};
 });
 if(!motion.frames.some(f=>f.tea>-85&&f.tea<-5)||!motion.frames.some(f=>f.coffee<-5&&f.coffee>-85)) throw Error('No smooth rotation in both directions');
 if(Math.abs(motion.frames.at(-1).tea)>1||Math.abs(motion.frames.at(-1).coffee+90)>1) throw Error('Final rotation');
 if(!motion.frames.some(f=>f.width>motion.before.width+5&&f.width<motion.frames.at(-1).width-5)) throw Error('No intermediate width');
 results.push('Smooth card expansion and both label rotations with intermediate frames');
 const tea=page.locator('[aria-controls="catalog-panel-tea"]');
 await tea.hover();await page.waitForTimeout(250);
 const hover=await tea.locator('.menu__category-label').evaluate(n=>({color:getComputedStyle(n).color,underline:getComputedStyle(n).textDecorationColor}));
 if(hover.color!=='rgb(237, 199, 158)'||hover.underline!==hover.color) throw Error('Brand hover '+JSON.stringify(hover));
 results.push('Caramel hover and underline match dark navigation');
 await page.mouse.move(0,0);
 for(const width of [1440,768,375,320]){
  await page.setViewportSize({width,height:1000});
  for(const button of await page.locator('[data-catalog-toggle]').all()){
   if(await button.getAttribute('aria-expanded')!=='true') await button.click();
   await page.waitForTimeout(750);
   const labels=await page.locator('[data-catalog-covers]').evaluate(c=>[...c.querySelectorAll('button')].map(b=>{const r=b.getBoundingClientRect(), l=b.querySelector('.menu__category-label').getBoundingClientRect();return {left:l.left-r.left,right:r.right-l.right,top:l.top-r.top,bottom:r.bottom-l.bottom};}));
   if(labels.some(l=>l.left<14||l.right<14||l.top<14||l.bottom<14)) throw Error(JSON.stringify({width,labels}));
   if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth)) throw Error('Overflow '+width);
  }
 }
 await page.emulateMedia({reducedMotion:'reduce'});
 await page.locator('[aria-controls="catalog-panel-coffee"]').click();
 if(await page.locator('[data-catalog-covers]').evaluate(n=>n.getAnimations({subtree:true}).length)) throw Error('Reduced motion');
 results.push('All label insets 320–1440px, rapid replacement, reduced motion');
 return results;
}
