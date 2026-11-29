const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const { execFileSync, spawn } = require('node:child_process');
const { once } = require('node:events');
const os = require('node:os');
const net = require('node:net');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '..');
const php = process.env.PROBIYOM_TEST_PHP || 'php';

async function main() {
  const temp = await fs.mkdtemp(path.join(os.tmpdir(), 'probiyom-st-release-'));
  let server;
  try {
    const web = path.join(temp, 'httpdocs');
    const privateDir = path.join(temp, 'private', 'probiyom-st');
    await fs.cp(path.join(root, 'st'), path.join(web, 'st'), { recursive: true });
    await fs.mkdir(path.join(privateDir, 'data', '.deleted'), { recursive: true });
    for (const name of ['st-pdo.php', 'st-staff-auth.php']) {
      await fs.copyFile(path.join(__dirname, name), path.join(privateDir, name));
    }
    await fs.copyFile(path.join(__dirname, 'st-staff.example.php'), path.join(privateDir, 'staff.php'));
    const source = path.join(privateDir, 'data', 'legacy.json');
    const quote = JSON.stringify({id:'legacy', workspace:'calisan1', data:{teklifNo:'T-OLD', musteriFirma:"Örnek ' firma", cart:[]}});
    await fs.writeFile(source, quote);
    await fs.writeFile(path.join(privateDir, 'data', '.deleted', 'old.json'), JSON.stringify({id:'old', data:{teklifNo:'T-OLD2'}}));
    const output = path.join(temp, 'transfer.sql');
    const migrate = () => execFileSync(php, [path.join(__dirname, 'st-migrate-json.php'), path.dirname(source), output], {encoding:'utf8', stdio:['ignore','pipe','pipe']});
    assert.match(migrate(), /Active: 1 \| Deleted: 1 \| Workspace review: 1/);
    assert.equal(await fs.readFile(source, 'utf8'), quote);
    assert.throws(migrate);
    const sql = await fs.readFile(output, 'utf8');
    assert.equal((sql.match(/^INSERT INTO offers/gm) || []).length, 2);
    assert.doesNotMatch(sql, /Örnek|INSERT INTO customers/);

    const html = await fs.readFile(path.join(web, 'st/index.html'), 'utf8');
    for (const [, script] of html.matchAll(/<script>([\s\S]*?)<\/script>/g)) new vm.Script(script);
    assert.doesNotMatch(html, /serverKey|btnServerSave/);
    assert.match(html, /btnPDF/);
    assert.match(html, /btnXLSX/);

    // The router injects a verified server identity only in this disposable fixture.
    const router = path.join(temp, 'router.php');
    await fs.writeFile(router, "<?php if (isset($_GET['fixture'])) { $_SERVER['REMOTE_USER'] = $_GET['fixture']; $_SERVER['AUTH_TYPE'] = 'Basic'; } return false;");
    const finder = net.createServer().listen(0,'127.0.0.1');
    await once(finder, 'listening');
    const port = finder.address().port;
    await new Promise(resolve => finder.close(resolve));
    const origin = 'http://127.0.0.1:' + port;
    server = spawn(php, ['-S', '127.0.0.1:' + port, '-t', web, router], {stdio:'ignore', windowsHide:true});
    const request = (route, options) => fetch(origin + route, options);
    for (let i = 0; ; i++) {
      try { await request('/st/'); break; }
      catch (error) { if(i === 30) throw error; await new Promise(resolve=>setTimeout(resolve,100)); }
    }
    const api = '/st/staff/api.php?action=';
    assert.equal((await request(api+'list', {headers:{'Remote-User':'latif', Authorization:'Basic bGF0aWY6eA=='}})).status,403);
    assert.equal((await request(api+'list&fixture=calisan1')).status,500); // private DB config deliberately absent
    const post = {method:'POST', headers:{Origin:origin, 'X-Requested-With':'XMLHttpRequest'}, body:'{}'};
    assert.equal((await request(api+'save&fixture=latif',post)).status,500); // authenticated admin reaches the absent database configuration
    assert.equal((await request(api+'save&fixture=calisan1',{...post, headers:{Origin:'https://example.invalid','X-Requested-With':'XMLHttpRequest'}})).status,403);
    assert.equal((await request('/st/share.php',{method:'POST',body:'not-a-token'})).status,404);
    assert.equal((await request('/st/share.php')).status,405);
    assert.equal((await request('/st/api.php?action=list')).status,410);
    assert.equal((await request('/private/probiyom-st/staff.php')).status,404);
    console.log('PASS: migration export, app script, staff role gates, sharing request validation and legacy API retirement.');
  } finally {
    if(server && server.exitCode === null){const exited=once(server,'close');server.kill();await exited;}
    await fs.rm(temp,{recursive:true,force:true});
  }
}
main().catch(error=>{console.error(error);process.exitCode=1;});
