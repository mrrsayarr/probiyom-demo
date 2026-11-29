const fs = require('node:fs');
const http = require('node:http');
const path = require('node:path');

const file = process.argv[2] ?? path.join(__dirname, '../st/index.html');
const html = fs.readFileSync(file);
const host = '127.0.0.1';
const port = 7084;

const server = http.createServer((req, res) => {
  if (req.headers.host !== host + ':' + port || !['GET', 'HEAD'].includes(req.method) || req.url !== '/') {
    res.writeHead(404).end();
    return;
  }
  res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' });
  res.end(req.method === 'HEAD' ? undefined : html);
});
server.listen(port, host, () => console.log('Probiyom: http://' + host + ':' + port + '/'));
