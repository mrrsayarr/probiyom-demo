const assert = require('node:assert/strict');
const { spawn, execFileSync } = require('node:child_process');
const fs = require('node:fs/promises');
const net = require('node:net');
const os = require('node:os');
const path = require('node:path');
const { once } = require('node:events');

const php = process.env.PROBIYOM_TEST_PHP || 'php';
const root = path.resolve(__dirname, '..');
const prodOrigin = 'https://www.probiyom.com';
const localOrigin = 'http://127.0.0.1:7084';
const quote = {
  teklifNo: 'T-ISOLATION-01', musteriFirma: 'Örnek Şirket', teklifTarihi: '2026-11-27',
  musteriIletisim: 'private@example.invalid', currency: 'EUR', grandTotal: 10.8,
  kdvOrani: '20', totals: { kdvTutari: 1.8, grandTotal: 10.8 },
  cart: [{ code: 'EX1', name: 'Ürün', unit: '1L', cartonQty: 12, priceExcl: 10, priceIncl: 12, qtyType: 'adet', qty: 1, discount: '10' }],
};

async function main() {
  const temp = await fs.mkdtemp(path.join(os.tmpdir(), 'probiyom-st-isolation-'));
  const docroot = path.join(temp, 'httpdocs');
  const privateDir = path.join(temp, 'private', 'probiyom-st');
  const dataDir = path.join(privateDir, 'data');
  const servers = [];
  try {
    await fs.mkdir(path.join(docroot, 'st'), { recursive: true });
    await fs.mkdir(dataDir, { recursive: true });
    await fs.copyFile(path.join(root, 'scripts/st-json-api.php'), path.join(docroot, 'st/api.php'));
    const cli = path.join(root, 'scripts/st-tokens.php');
    const run = (...args) => execFileSync(php, [cli, ...args], { encoding:'utf8' }).trim();
    const authA = run('issue', privateDir, 'workspace-a');
    const authB = run('issue', privateDir, 'workspace-b');
    const authAdmin = run('issue', privateDir, 'latif', 'admin');
    const idA = authA.split('.')[0];
    assert.ok(!run('list', privateDir).includes(authA));
    assert.ok(!(await fs.readFile(path.join(privateDir, 'tokens.json'),'utf8')).includes(authA));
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
    async function request(base, action, status, { origin = prodOrigin, auth, body, method } = {}) {
      const response = await fetch(base + '/st/api.php?action=' + action, {
        method: method || (body ? 'POST' : 'GET'),
        headers: { Origin: origin, ...(auth ? { Authorization: 'Bearer ' + auth } : {}), ...(body ? { 'Content-Type': 'application/json' } : {}) },
        body: body ? JSON.stringify(body) : undefined,
      });
      assert.equal(response.status, status, action);
      return response;
    }
    const oldShared = 'a'.repeat(64);
    await request(web, 'list', 401, { auth: oldShared });
    await request(web, 'list', 401, { auth: idA + '.' + '0'.repeat(64) });
    await request(web, 'list', 403, { origin: 'null', auth: authA });
    await request(web, 'list', 200, { origin: localOrigin, auth: authA });

    const create = async (base, auth, data, owner) => {
      const response = await request(base, 'save', 200, { auth, body: { workspace: owner, data } });
      const result = await response.json();
      assert.match(result.id, /^[a-f0-9]{32}$/);
      return result.id;
    };
    const a = await create(web, authA, { ...quote, teklifNo: 'A-1' }, 'workspace-b');
    const b = await create(local, authB, { ...quote, teklifNo: 'B-1' }, 'workspace-a');
    const listA = await (await request(web, 'list', 200, { auth: authA })).json();
    const listB = await (await request(web, 'list', 200, { auth: authB })).json();
    assert.deepEqual(listA.records.map(r => r.id), [a]);
    assert.deepEqual(listB.records.map(r => r.id), [b]);
    assert.equal(listA.records[0].workspace, 'workspace-a');
    assert.equal(listB.records[0].workspace, 'workspace-b');
    await request(web, 'get&id=' + b, 404, { auth: authA });
    const loadedA = await (await request(web, 'get&id=' + a, 200, { auth: authA })).json();
    await request(web, 'save', 404, { auth: authA, body: { id: b, revision: '0'.repeat(64), data: quote } });
    await request(web, 'delete', 404, { auth: authA, body: { id: b, revision: '0'.repeat(64) } });
    await request(web, 'get&id=' + a, 404, { auth: authB });
    await request(web, 'save', 404, { auth: authB, body: { id: a, revision: loadedA.record.revision, data: quote } });
    await request(web, 'delete', 404, { auth: authB, body: { id: a, revision: loadedA.record.revision } });
    const discarded = await create(web, authA, quote, 'workspace-b');
    const deletion = await (await request(web, 'get&id=' + discarded, 200, { auth: authA })).json();
    await request(web, 'delete', 200, { auth: authA, body: {id:discarded, revision:deletion.record.revision} });
    await request(web, 'get&id=' + discarded, 404, {auth:authA});
    await request(web, 'save', 403, { auth: authAdmin, body: { data: quote } });
    await request(web, 'delete', 403, { auth: authAdmin, body: { id: a, revision: loadedA.record.revision } });
    const adminList = await (await request(web, 'list', 200, { auth: authAdmin })).json();
    assert.ok(adminList.records.some(r => r.id === a) && adminList.records.some(r => r.id === b));

    // Ownerless records from the shared archive are visible only to administrators.
    await fs.writeFile(path.join(dataDir, 'legacy-record.json'), JSON.stringify({ id: 'legacy-record', data: quote }));
    await request(web, 'get&id=legacy-record', 404, { auth: authA });
    await request(web, 'get&id=legacy-record', 200, { auth: authAdmin });

    const storedA = JSON.parse(await fs.readFile(path.join(dataDir, a + '.json'), 'utf8'));
    assert.equal(storedA.workspace, 'workspace-a');
    assert.equal(await fs.stat(path.join(docroot, 'private')).then(() => true, () => false), false);
    assert.equal((await fetch(web + '/private/probiyom-st/tokens.json')).status, 404);
    run('revoke', privateDir, idA);
    await request(web, 'list', 401, { auth: authA });
    await request(web, 'get&id=' + b, 200, { auth:authB });

    // The established archive backup/restore format must continue to preserve private quote files.
    const backupScript = path.join(root, 'scripts/st-archive.php');
    const scheduledScript = path.join(privateDir, 'st-archive.php');
    await fs.copyFile(backupScript, scheduledScript);
    const backup = execFileSync(php, [scheduledScript], { encoding: 'utf8' }).trim();
    const restored = path.join(temp, 'restore', 'private', 'probiyom-st');
    await fs.mkdir(restored, { recursive: true });
    execFileSync(php, [backupScript, 'restore', restored, backup], { encoding: 'utf8' });
    for (const id of [a, b, 'legacy-record']) {
      assert.deepEqual(await fs.readFile(path.join(restored, 'data', id + '.json')), await fs.readFile(path.join(dataDir, id + '.json')));
    }
    assert.equal((await fs.readdir(restored)).includes('tokens.json'), false);

    const preflight = await fetch(local + '/st/api.php?action=list', {
      method: 'OPTIONS', headers: { Origin: localOrigin, 'Access-Control-Request-Method': 'GET', 'Access-Control-Request-Headers': 'authorization' },
    });
    assert.equal(preflight.status, 204);
    assert.equal(preflight.headers.get('access-control-allow-origin'), localOrigin);
    assert.match(preflight.headers.get('access-control-allow-headers') || '', /authorization/i);
    console.log('PASS: workspace isolation, roles, token revocation, private token storage, CORS, and archive restore.');
  } finally {
    for (const { server, exited } of servers) { server.kill(); await exited; }
    await fs.rm(temp, { recursive: true, force: true });
  }
}

main().catch(error => { console.error(error); process.exitCode = 1; });
