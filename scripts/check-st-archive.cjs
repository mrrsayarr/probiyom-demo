const assert = require('node:assert/strict');
const { spawn, execFileSync } = require('node:child_process');
const { randomBytes, createHash } = require('node:crypto');
const fs = require('node:fs/promises');
const net = require('node:net');
const os = require('node:os');
const path = require('node:path');
const { once } = require('node:events');

const php = process.env.PROBIYOM_TEST_PHP || 'php';
const root = path.resolve(__dirname, '..');
const webOrigin = 'https://www.probiyom.com';
const quote = {
  teklifNo: 'T-TEST-01', musteriFirma: 'Örnek Şirket', teklifTarihi: '2026-11-27',
  musteriIletisim: 'private@example.invalid', currency: 'EUR', grandTotal: 10.8,
  kdvOrani: '20', totals: { kdvTutari: 1.8, grandTotal: 10.8 },
  cart: [{ code: 'EX1', name: 'Ürün', unit: '1L', cartonQty: 12, priceExcl: 10, priceIncl: 12, qtyType: 'adet', qty: 1, discount: '10' }],
};

async function main() {
  const temp = await fs.mkdtemp(path.join(os.tmpdir(), 'probiyom-st-archive-'));
  const docroot = path.join(temp, 'httpdocs');
  const privateDir = path.join(temp, 'private', 'probiyom-st');
  const servers = [];
  const key = randomBytes(32).toString('hex');
  try {
    await fs.mkdir(path.join(docroot, 'st'), { recursive: true });
    await fs.mkdir(path.join(privateDir, 'data'), { recursive: true });
    await fs.copyFile(path.join(root, 'st/api.php'), path.join(docroot, 'st/api.php'));
    await fs.writeFile(path.join(privateDir, 'config.json'), JSON.stringify({ key_sha256: createHash('sha256').update(key).digest('hex') }));
    async function start() {
      const finder = net.createServer().listen(0, '127.0.0.1');
      await once(finder, 'listening');
      const port = finder.address().port;
      await new Promise(resolve => finder.close(resolve));
      const server = spawn(php, ['-S', '127.0.0.1:' + port, '-t', docroot], { stdio: 'ignore', windowsHide: true });
      const exited = new Promise(resolve => { server.once('close', resolve); server.once('error', resolve); });
      servers.push({ server, exited });
      const base = 'http://127.0.0.1:' + port;
      for (let attempt = 0; ; attempt++) {
        try { await fetch(base + '/st/api.php?action=ping'); return base; }
        catch (error) { if (attempt === 30) throw error; await new Promise(resolve => setTimeout(resolve, 100)); }
      }
    }
    const [web, local] = await Promise.all([start(), start()]);
    async function request(base, action, status, { origin = webOrigin, apiKey = key, deleteKey, body } = {}) {
      const response = await fetch(base + '/st/api.php?action=' + action, {
        method: body ? 'POST' : 'GET',
        headers: { Origin: origin, 'X-Api-Key': apiKey, ...(deleteKey ? { 'X-Delete-Key': deleteKey } : {}), ...(body ? { 'Content-Type': 'application/json' } : {}) },
        body: body ? JSON.stringify(body) : undefined,
      });
      assert.equal(response.status, status, action);
      return response;
    }
    const preflight = await fetch(local + '/st/api.php?action=list', {
      method: 'OPTIONS', headers: { Origin: 'null', 'Access-Control-Request-Method': 'GET', 'Access-Control-Request-Headers': 'x-api-key' },
    });
    assert.equal(preflight.status, 204);
    assert.equal(preflight.headers.get('access-control-allow-origin'), 'null');
    await request(web, 'list', 401, { apiKey: 'wrong' });
    await request(web, 'save', 401, { apiKey: '', body: { data: quote } });
    await request(web, 'save', 400, { body: { data: { ...quote, cart: [] } } });
    await request(web, 'save', 400, { body: { data: { ...quote, cart: [{ ...quote.cart[0], qty: 'invalid' }] } } });
    await request(web, 'save', 413, { body: { data: { ...quote, teklifNot: 'a'.repeat(1048576) } } });
    const records = await Promise.all(Array.from({ length: 12 }, async (_, index) => {
      const browser = index % 2 ? local : web;
      const data = { ...quote, teklifNo: 'T-TEST-' + index };
      const response = await request(browser, 'save', 200, { origin: index % 2 ? 'null' : webOrigin, body: { data } });
      const result = await response.json();
      assert.match(result.id, /^[a-f0-9]{32}$/);
      return { id: result.id, data };
    }));
    assert.equal(new Set(records.map(record => record.id)).size, records.length);
    const listing = await (await request(local, 'list&summary=1', 200, { origin: 'null' })).json();
    assert.equal(listing.records.length, records.length);
    assert.equal(listing.records[0].data.cartCount, 1);
    assert.ok(!Object.hasOwn(listing.records[0].data, 'musteriIletisim'));
    const first = records[0];
    const loaded = await (await request(web, 'get&id=' + first.id, 200)).json();
    assert.deepEqual(loaded.record.data, { ...first.data, id: first.id });
    assert.match(loaded.record.revision, /^[a-f0-9]{64}$/);
    const updated = await (await request(web, 'save', 200, {
      body: { id: first.id, revision: loaded.record.revision, data: { ...first.data, musteriFirma: 'Güncellendi' } },
    })).json();
    assert.notEqual(updated.revision, loaded.record.revision);
    await request(local, 'save', 409, { origin: 'null',
      body: { id: first.id, revision: loaded.record.revision, data: { ...first.data, musteriFirma: 'Eski sürüm' } } });
    assert.equal((await (await request(web, 'get&id=' + first.id, 200)).json()).record.data.musteriFirma, 'Güncellendi');
    await request(web, 'save', 409, { body: { id: first.id, data: first.data, createOnly: true } });
    await request(web, 'delete', 403, { body: { id: first.id } });
    assert.equal((await fetch(web + '/private/probiyom-st/data/' + first.id + '.json')).status, 404);
    const backupScript = path.join(root, 'scripts/st-archive.php');
    const scheduledScript = path.join(privateDir, 'st-archive.php');
    await fs.copyFile(backupScript, scheduledScript);
    const backup = execFileSync(php, [scheduledScript], { encoding: 'utf8' }).trim();
    const restored = path.join(temp, 'restore', 'private', 'probiyom-st');
    await fs.mkdir(restored, { recursive: true });
    execFileSync(php, [backupScript, 'restore', restored, backup], { encoding: 'utf8' });
    const restoredFiles = await fs.readdir(path.join(restored, 'data'));
    assert.equal(restoredFiles.length, records.length);
    for (const record of records) {
      const name = record.id + '.json';
      assert.deepEqual(await fs.readFile(path.join(restored, 'data', name)), await fs.readFile(path.join(privateDir, 'data', name)));
    }
    assert.throws(() => execFileSync(php, [backupScript, 'restore', restored, backup], { stdio: 'pipe' }));
    const deleteKey = randomBytes(32).toString('hex');
    await fs.writeFile(path.join(privateDir, 'config.json'), JSON.stringify({
      key_sha256: createHash('sha256').update(key).digest('hex'),
      delete_key_sha256: createHash('sha256').update(deleteKey).digest('hex'),
    }));
    const enabled = await (await request(web, 'list&summary=1', 200)).json();
    assert.equal(enabled.deleteEnabled, true);
    const target = enabled.records.find(record => record.id === first.id);
    await request(web, 'delete', 403, { deleteKey: key, body: { id: first.id, revision: target.revision } });
    await request(web, 'delete', 409, { deleteKey, body: { id: first.id, revision: loaded.record.revision } });
    await request(local, 'delete', 200, { origin: 'null', deleteKey, body: { id: first.id, revision: target.revision } });
    await request(web, 'get&id=' + first.id, 404);
    await request(web, 'save', 409, { body: { id: first.id, data: first.data } });
    assert.equal(JSON.parse(await fs.readFile(path.join(privateDir, 'data', '.deleted', first.id + '.json'))).data.musteriFirma, 'Güncellendi');
    console.log('PASS: authentication, CORS, validation, concurrent saves, private storage, backup and restore.');
  } finally {
    for (const { server, exited } of servers) { server.kill(); await exited; }
    await fs.rm(temp, { recursive: true, force: true });
  }
}

main().catch(error => { console.error(error); process.exitCode = 1; });
