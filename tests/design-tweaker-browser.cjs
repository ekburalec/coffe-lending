async page => {
 const errors=[];
 page.on('pageerror', e=>errors.push(e.message));
 await page.reload();
 await page.locator('[data-tweaker-open]').click();
 const palette=()=>page.evaluate(()=>['bg','surface','accent','heading','text'].map(k=>getComputedStyle(document.documentElement).getPropertyValue('--color-'+k)));
 const before=await palette();
 await page.locator('[name=pair]').selectOption('sans');
 await page.locator('[name=hero]').selectOption('georgia');
 await page.locator('[name=width]').fill('1280');
 await page.locator('[name=width]').dispatchEvent('input');
 await page.locator('[name=noise]').check();
 if(await page.locator('.hero__title').evaluate(el=>getComputedStyle(el).fontFamily)!=='Georgia, serif') throw Error('Hero font failed');
 await page.evaluate(()=>{
  const create=URL.createObjectURL.bind(URL);
  URL.createObjectURL=blob=>{window.tweakerExportBlob=blob;return create(blob);};
  const click=HTMLAnchorElement.prototype.click;
  HTMLAnchorElement.prototype.click=function(){if(!this.download)click.call(this);};
 });
 await page.locator('[data-tweaker-export]').click();
 const downloaded=await page.evaluate(async()=>await window.tweakerExportBlob.text());
 await page.locator('[data-tweaker-reset]').click();
 if(await page.evaluate(()=>document.documentElement.style.getPropertyValue('--container-width'))!=='') throw Error('Reset failed');
 await page.locator('[data-tweaker-file]').setInputFiles({name:'settings.json',mimeType:'application/json',buffer:Buffer.from(downloaded)});
 await page.waitForFunction(()=>document.querySelector('[name=width]').value==='1280');
 await page.locator('[data-tweaker-file]').setInputFiles({name:'invalid.json',mimeType:'application/json',buffer:Buffer.from('{"version":1,"settings":{"width":"bad"}}')});
 if(await page.locator('[name=width]').inputValue()!=='1280') throw Error('Invalid import changed state');
 await page.mouse.move(0,0); await page.waitForTimeout(4300);
 if(JSON.stringify(before)!==JSON.stringify(await palette())) throw Error('Palette changed');
 const colors={'bg':'#123456','surface':'#abcdef','accent':'#654321','heading':'#234567','text':'#345678'};
 for(const [key,value] of Object.entries(colors)){
  await page.locator('[name="color-'+key+'"]').fill(value);
  await page.locator('[name="color-'+key+'"]').dispatchEvent('input');
  if(await page.evaluate(k=>getComputedStyle(document.documentElement).getPropertyValue('--color-'+k),key)!==value) throw Error('Color not applied: '+key);
 }

 await page.locator('[data-tweaker-export]').click();
 const colorJson=await page.evaluate(async()=>await window.tweakerExportBlob.text());
 await page.locator('[data-tweaker-reset]').click();
 if(JSON.stringify(before)!==JSON.stringify(await palette())) throw Error('Color reset failed');
 await page.locator('[data-tweaker-file]').setInputFiles({name:'colors.json',mimeType:'application/json',buffer:Buffer.from(colorJson)});
 await page.waitForFunction(()=>document.querySelector('[name="color-bg"]').value==='#123456');
 const exported=JSON.parse(colorJson);
 if(!exported.css.includes('--color-bg: #123456')) throw Error('Color CSS not exported');
 exported.settings['color-bg']='red; background:url(https://example.com)';
 await page.locator('[data-tweaker-file]').setInputFiles({name:'invalid-color.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(exported))});
 await page.waitForTimeout(100);
 await page.mouse.move(0,0); await page.waitForTimeout(4300);
 if(await page.locator('[name="color-bg"]').inputValue()!=='#123456') throw Error('Invalid color import changed state');
 for(const width of [1440,320]){
  await page.setViewportSize({width,height:700});
  const rect=await page.locator('[data-tweaker]').boundingBox();
  if(rect.x<0||rect.x+rect.width>width) throw Error('Panel overflows viewport');
  await page.locator('[data-tweaker-reset]').click();
 }
 await page.locator('[name=motion]').uncheck();
 await page.emulateMedia({reducedMotion:'reduce'});
 await page.locator('[data-tweaker-close]').press('Escape');
 if(!await page.locator('[data-tweaker]').isHidden()) throw Error('Escape failed');
 if(!await page.locator('[data-tweaker-open]').evaluate(el=>el===document.activeElement)) throw Error('Focus not restored');
 if(errors.length) throw Error(errors.join(';'));
 return {passed:['font preview','export/import round trip','invalid import','reset','unchanged initial palette','five editable colors','color reset and export/import','invalid color rejection','320px and desktop','Escape and focus'],errors};
}
