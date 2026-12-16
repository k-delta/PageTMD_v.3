import assert from 'node:assert/strict';
import {readFileSync, writeFileSync, renameSync, unlinkSync} from 'node:fs';
import {dirname, resolve} from 'node:path';
import {pathToFileURL} from 'node:url';
import {execFileSync} from 'node:child_process';
import {createHash} from 'node:crypto';

const configPath = process.env.TMD_TEST_WP_FIXTURE ?? '';
if (!/^\/tmp\/tmd-catalog-wp\.[a-zA-Z0-9]+\/browser\.env\.json$/.test(configPath)) {
    throw new Error('Use only the disposable WordPress fixture');
}
const root = dirname(configPath);
const {url, secret, source} = JSON.parse(readFileSync(configPath, 'utf8'));
if (!/^http:\/\/127\.0\.0\.1:[1-9][0-9]{0,4}$/.test(url) ||
    source !== root + '/source.json' || !/^[a-f0-9]{64}$/.test(secret)) throw new Error('Invalid local fixture');
const inventory = resolve(process.env.TMD_TEST_INVENTARIO_ROOT ?? '');
const {chromium} = await import(pathToFileURL(inventory + '/node_modules/playwright/index.mjs').href);
const {expect} = await import(pathToFileURL(inventory + '/node_modules/@playwright/test/index.mjs').href);
const {makeCatalogRefreshEvent, signCatalogRefresh, sendCatalogRefresh} = await import(
    pathToFileURL(inventory + '/functions/src/application/usecases/EquipmentWebCatalogRefresh.ts').href
);
const endpoint = url + '/wp-json/tmd/v1/catalog-refresh';
const canonical = 'https://catalog-fixture.invalid/wp-json/tmd/v1/catalog-refresh';
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
const fixtureSource = value => {
    writeFileSync(source + '.next', JSON.stringify(value));
    renameSync(source + '.next', source);
};
const localRequest = async (target, options) => {
    assert.equal(String(target), canonical);
    return await fetch(endpoint, options);
};
const send = event => sendCatalogRefresh(event, canonical, secret, localRequest);
const signedResponse = event => fetch(endpoint, {
    ...signCatalogRefresh(event, secret, Date.now()), method: 'POST', redirect: 'error'
});
const snapshot = () => JSON.parse(execFileSync('php', ['-r',
    'require $argv[1]."/wp-load.php"; echo json_encode(tmd_inventory_read_event_snapshot());',
    root + '/wordpress'], {encoding: 'utf8'}));
const event = (kind, id) => makeCatalogRefreshEvent(kind, Date.now() - 1200, id);
const payload = items => ({ok: true, count: items.length, items, generatedAt: new Date().toISOString()});
const item = (id, type, brand, promotion) => ({
    id, tipo: type, marca: brand, modelo: type === 'montacargas' ? 'Modelo ' + id : '',
    referencia: type === 'bateria' ? 'Referencia ' + id : '', estado: {codigo: 1, nombre: 'Disponible'},
    especificaciones: type === 'montacargas'
        ? {subtipo: 'REACH', capacidad_ton: 2, alturaMastilContraido_m: 2.5, alturaLevantamiento_m: 7}
        : {voltaje_v: id === 'battery-2' ? 24 : 48, amperaje_ah: 625},
    media: {imagenPrincipal: url + '/fixture-image.svg'},
    ...(promotion ? {promocion: promotion} : {})
});
const offer = (porcentaje, fechaFin = null) => ({porcentaje, fechaFin});
const digest = items => createHash('sha256').update(items.filter(item => item.promocion).map(item =>
    Buffer.from(item.id, 'utf8').toString('hex') + ':' + item.promocion.porcentaje + ':' +
    (item.promocion.fechaFin === null ? '-' : Math.floor(Date.parse(item.promocion.fechaFin) / 1000))
).sort().join('\n')).digest('hex');

writeFileSync(root + '/wordpress/fixture-image.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="320" height="240"><rect width="320" height="240" fill="#eee"/></svg>');
const disabled = root + '/refresh-disabled';
writeFileSync(disabled, '');
try {
    assert.equal((await fetch(endpoint, {method: 'POST'})).status, 503);
} finally {
    unlinkSync(disabled);
}
assert.equal((await fetch(endpoint, {method: 'POST'})).status, 403);
const first = event('change', 'initial');
const tampered = signCatalogRefresh(first, secret, Date.now());
assert.equal((await fetch(endpoint, {...tampered, body: tampered.body + ' ', method: 'POST'})).status, 403);
const expiry = new Date(Math.floor(Date.now() / 1000 + 180) * 1000).toISOString();
const machines = Array.from({length: 14}, (_, index) => item('machine-' + (index + 1),
    'montacargas', index === 0 ? 'CROWN' : 'TOYOTA', index === 0 ? offer(20, expiry) : index === 1 ? offer(35) : null));
const battery = item('battery-1', 'bateria', 'BATERIA', offer(15));
const otherBattery = item('battery-2', 'bateria', 'BATERIA');
const items = [...machines, battery, otherBattery];
fixtureSource(payload(items));
const confirmation = await send(first);
assert.equal(confirmation.promotionDigest, digest(items));
const persisted = snapshot();
assert.equal(persisted.items.length, 16);
assert.equal(persisted.generatedAt, new Date(confirmation.sourceVersion).toISOString());
const replay = await send(first);
assert.equal(replay.sourceVersion, confirmation.sourceVersion);
assert.equal(replay.validUntil, confirmation.validUntil);
assert.deepEqual(snapshot(), persisted);
console.log('OK: signed REST request, MariaDB snapshot and exact replay; disabled and tampered requests denied');

const browser = await chromium.launch();
async function context(options = {}) {
    const ctx = await browser.newContext({...options, serviceWorkers: 'block'});
    await ctx.route('**/*', route => new URL(route.request().url()).origin === url ? route.continue() : route.abort());
    return ctx;
}
try {
    const ssr = await context({javaScriptEnabled: false});
    const ssrPage = await ssr.newPage();
    const response = await ssrPage.goto(url + '/equipos/?api_promocion=1&api_marca=CROWN');
    assert.match(response.headers()['cache-control'] ?? '', /no-store/);
    await expect(ssrPage.locator('.tmd-api-grid article')).toHaveCount(1);
    await expect(ssrPage.locator('.tmd-api-grid .tmd-api-promotion')).toHaveText('PROMOCIÓN 20% OFF');
    await expect(ssrPage.locator('[data-equipment-promo]')).toBeVisible();
    await expect(ssrPage.locator('[data-equipment-slide="0"] [data-equipment-ticket]')).toHaveCount(2);
    await expect(ssrPage.locator('[data-api-promotion-track]')).toHaveCount(0);
    await ssr.close();
    console.log('OK: PHP SSR filters, badges and no-store');
    for (const width of [1440, 390]) {
        const ctx = await context({viewport: {width, height: 900}, isMobile: width === 390, hasTouch: width === 390});
        const page = await ctx.newPage();
        const pageErrors = [];
        page.on('pageerror', error => pageErrors.push(error.message));
        await page.clock.install({time: new Date()});
        await page.goto(url + '/equipos/');
        await expect(page.locator('.tmd-api-grid article')).toHaveCount(12);
        await expect(page.getByRole('button', {name: 'Página siguiente'})).toBeEnabled();
        await page.getByRole('button', {name: 'Página siguiente'}).click();
        await expect(page.locator('.tmd-api-grid article')).toHaveCount(2);
        const carousel = page.locator('[data-equipment-promo]');
        await carousel.getByRole('button', {name: 'Promoción siguiente'}).click();
        await expect(carousel.locator('[data-equipment-slide="35"]')).toBeVisible();
        await carousel.getByRole('button', {name: 'Promoción anterior'}).click();
        await expect(carousel.locator('[data-equipment-slide="0"]')).toBeVisible();
        const cta = carousel.getByRole('link', {name: 'Ver equipos en promoción'});
        await cta.focus();
        await cta.press('Enter');
        await expect(page.locator('[name="api_promocion"]')).toHaveValue('1');
        await expect(page.locator('[data-equipment-count]')).toHaveText('2 equipos en promoción');
        await expect(page.locator('.tmd-api-grid article')).toHaveCount(2);
        await page.locator('[name="api_marca"]').selectOption('CROWN');
        await expect(page.locator('.tmd-api-grid article')).toHaveCount(1);
        await expect(page.locator('.tmd-api-grid .tmd-api-promotion')).toHaveText('PROMOCIÓN 20% OFF');
        assert.equal(new URL(page.url()).searchParams.get('api_promocion'), '1');
        assert.equal(new URL(page.url()).searchParams.get('api_marca'), 'CROWN');
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2));
        const detail = page.locator('.tmd-api-grid').getByRole('link', {name: 'Ver ficha'});
        await detail.click();
        await expect(page.locator('.tmd-api-detail .tmd-api-promotion')).toHaveText('PROMOCIÓN 20% OFF');
        const quote = await page.locator('.tmd-api-detail .tmd-api-quote').getAttribute('href');
        assert.equal(new URL(quote).searchParams.get('equipo_id'), 'machine-1');
        await page.clock.fastForward(240_000);
        await expect(page.locator('.tmd-api-detail .tmd-api-promotion')).toHaveCount(0);
        await page.goto(url + '/energia/');
        await expect(page.locator('.tmd-api-grid article')).toHaveCount(2);
        await page.locator('[name="api_voltaje"]').selectOption('48 V');
        await page.getByRole('link', {name: 'Ver baterías en promoción'}).click();
        await expect(page.locator('[data-equipment-count]')).toHaveText('1 batería en promoción');
        await expect(page.locator('.tmd-api-card-summary')).toHaveText('48 V · 625 Ah');
        await expect(page.locator('.tmd-api-grid article')).toHaveCount(1);
        await expect(page.locator('.tmd-api-grid .tmd-api-promotion')).toHaveText('PROMOCIÓN 15% OFF');
        await page.clock.fastForward(31 * 60_000);
        await expect(page.locator('[data-equipment-promo]')).toBeVisible();
        await expect(page.locator('[data-equipment-promo-preview]')).toBeVisible();
        await expect(page.locator('.tmd-api-grid article')).toHaveCount(0);
        await expect(page.locator('[data-tmd-api-empty]')).toBeVisible();
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2));
        assert.deepEqual(pageErrors, []);
        await ctx.close();
        console.log('OK: Chromium ' + width + 'px; paging, keyboard CTA, combined filters, quote identity and expiration');
    }
    await wait(3100);
    const withdraw = event('change', 'withdraw');
    // Move the invalidation version beyond the initial source.
    assert.ok(withdraw.version >= confirmation.sourceVersion);
    fixtureSource({fail: true});
    assert.equal((await signedResponse(withdraw)).status, 503);
    assert.deepEqual(snapshot(), persisted);
    const ctx = await context({javaScriptEnabled: false});
    const page = await ctx.newPage();
    await page.goto(url + '/equipos/');
    await expect(page.locator('.tmd-api-grid article')).toHaveCount(12);
    await expect(page.locator('[data-equipment-promo-preview]')).toBeVisible();
    await expect(page.locator('.tmd-api-promotion')).toHaveCount(0);
    await ctx.close();
    console.log('OK: known invalidation suppresses stale promotions despite source outage');
    await wait(3100);
    const remaining = [battery, otherBattery];
    const reconcile = event('reconcile', 'recovery');
    fixtureSource(payload(remaining));
    const recovered = await send(reconcile);
    assert.equal(recovered.promotionDigest, digest(remaining));
    assert.equal(snapshot().items.length, 2);
    const older = await send(first);
    assert.equal(older.sourceVersion, recovered.sourceVersion);
    assert.equal(older.validUntil, recovered.validUntil);
    await wait(3100);
    const empty = event('change', 'empty');
    fixtureSource(payload([]));
    const emptyReceipt = await send(empty);
    assert.equal(emptyReceipt.promotionDigest, digest([]));
    assert.deepEqual(snapshot().items, []);
    const finalContext = await context({javaScriptEnabled: false});
    const finalPage = await finalContext.newPage();
    await finalPage.goto(url + '/energia/');
    await expect(finalPage.locator('.tmd-api-grid article')).toHaveCount(0);
    await expect(finalPage.locator('[data-equipment-promo-preview]')).toBeVisible();
    await finalContext.close();
    console.log('OK: reconciliation, out-of-order replay and authoritative empty catalog');
} finally {
    await browser.close();
}
