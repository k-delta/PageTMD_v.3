import { createRequire } from 'node:module';
import { readFile, mkdir } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import os from 'node:os';
import assert from 'node:assert/strict';
const root=process.cwd();
const require=createRequire(path.join(os.homedir(),'Desktop/Inventario/package.json'));
const {chromium}=require('playwright');
const theme=path.join(root,'wp-content/themes/blocksy-child');
const assets=new Set(['css/tmd-mega-menu.css','css/tmd-mobile-menu.css','css/tmd-inventory-api.css','css/tmd-parts-catalog.css','js/tmd-mega-menu.js','js/tmd-parts-catalog.js']);
const svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 480 360"><rect width="480" height="360" fill="#e1e7ef"/><text x="240" y="182" text-anchor="middle" fill="#34425a" font-size="24">Foto de prueba</text></svg>';
const browser=await chromium.launch({headless:true});
await mkdir(path.join(root,'.playwright-mcp','parts'),{recursive:true});
try {
  for (const viewport of [{width:1280,height:900},{width:390,height:844},{width:1025,height:768}]) {
    const context=await browser.newContext({viewport,serviceWorkers:'block'});
    const page=await context.newPage();
    const errors=[];
    page.on('pageerror',error=>errors.push(String(error)));
    await page.route('**/*',async route=>{
      const url=new URL(route.request().url());
      if (url.hostname==='example.test' && url.pathname==='/repuestos/') {
        const body=execFileSync('php',['tests/fixtures/tmd-parts-browser.php',url.search.slice(1)],{cwd:root,encoding:'utf8'});
        return route.fulfill({status:200,contentType:'text/html; charset=utf-8',body,headers:{'Cache-Control':'no-store'}});
      }
      if (url.hostname==='example.test' && url.pathname.startsWith('/theme/assets/')) {
        const file=url.pathname.slice('/theme/assets/'.length);
        if (assets.has(file)) return route.fulfill({status:200,contentType:file.endsWith('.css')?'text/css':'text/javascript',body:await readFile(path.join(theme,'assets',file))});
      }
      if (route.request().resourceType()==='image') return route.fulfill({status:200,contentType:'image/svg+xml',body:svg});
      return route.abort();
    });
    await page.goto('https://example.test/repuestos/?disabled=1');
    assert.equal(await page.locator('a[href="https://example.test/repuestos/"]').count(),0);
    await page.goto('https://example.test/repuestos/?no_page=1');
    assert.equal(await page.locator('a[href="https://example.test/repuestos/"]').count(),0);
    await page.goto('https://example.test/repuestos/');
    await page.locator('.tmd-parts-card').first().waitFor();
    assert.equal(await page.locator('.tmd-parts-card').count(),12);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'no horizontal overflow at '+viewport.width);
    if(viewport.width<=1024) {
      await page.getByRole('button',{name:'Abrir menú'}).click();
      await page.getByRole('link',{name:'Repuestos',exact:true}).waitFor({state:'visible'});
      await page.keyboard.press('Escape');
      await page.locator('#tmd-mm-mobile-drawer').waitFor({state:'hidden'});
    } else {
      await page.getByRole('link',{name:'REPUESTOS',exact:true}).waitFor({state:'visible'});
    }
    await page.screenshot({path:'.playwright-mcp/parts/list-'+viewport.width+'.png',fullPage:true});
    await page.getByRole('link',{name:'Siguiente',exact:true}).click();
    assert.equal(await page.locator('.tmd-parts-card').count(),2);
    await page.locator('input[name=q]').fill('Sensor de prueba 02');
    await page.getByRole('button',{name:'Buscar',exact:true}).click();
    assert.equal(await page.locator('.tmd-parts-card').count(),1);
    assert.equal(await page.locator('.tmd-parts-card .tmd-parts-state').innerText(),'Usado · Consultar disponibilidad');
    assert.match(await page.getByRole('link',{name:'Cotizar',exact:true}).getAttribute('href'),/tmd_repuesto=part-02$/);
    await page.getByRole('link',{name:'Ver ficha',exact:true}).click();
    await page.getByRole('heading',{name:'Sensor de prueba 02',exact:true}).waitFor();
    await page.getByText('CURTIS',{exact:true}).waitFor({state:'visible'});
    await page.getByText('Sensores',{exact:true}).waitFor({state:'visible'});
    await page.getByText('24 V',{exact:true}).waitFor({state:'visible'});
    await page.getByText('12.5 mm',{exact:true}).waitFor({state:'visible'});
    assert.equal(await page.locator('.tmd-parts-gallery img').count(),1);
    assert.equal(await page.locator('[data-parts-promotion-until]').count(),0);
    await page.screenshot({path:'.playwright-mcp/parts/detail-'+viewport.width+'.png',fullPage:true});
    await page.getByRole('link',{name:'Volver al catálogo'}).click();
    assert.equal(await page.locator('input[name=q]').inputValue(),'Sensor de prueba 02');
    await page.locator('input[name=q]').fill('OEM-DEMO');
    await page.getByRole('button',{name:'Buscar',exact:true}).click();
    assert.equal(await page.locator('.tmd-parts-card').count(),12);
    await page.locator('input[name=q]').fill('CURTIS');
    await page.getByRole('button',{name:'Buscar',exact:true}).click();
    assert.equal(await page.locator('.tmd-parts-card').count(),12);
    await page.goto('https://example.test/repuestos/?promocion=1');
    assert.equal(await page.locator('.tmd-parts-card').count(),1);
    await page.locator('[data-parts-promotion-until]').evaluate(el=>{el.dataset.partsPromotionUntil=String(Date.now()-1);document.dispatchEvent(new Event('visibilitychange'));});
    await page.locator('[data-parts-expired]').waitFor({state:'visible'});
    await page.goto('https://example.test/repuestos/');
    await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
    await page.locator('[data-parts-expired]').waitFor({state:'visible'});
    assert.deepEqual(errors,[]);
    await context.close();
    console.log('OK Chromium '+viewport.width+'px: gated navigation, filtering, pagination, detail, quote identity, expiry');
  }
} finally { await browser.close(); }
