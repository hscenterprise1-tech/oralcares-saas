// A round-robin front for N single-request PHP worker processes: the shape of an FPM static pool, on one laptop.
//   node rr_proxy.cjs <listenPort> <upstreamPort> [<upstreamPort> ...]
// Each upstream is its own `php -S` process, which serves one request at a time; the proxy hands each new
// request to the next one, so N requests run at once. Throwaway QA use only.
const http = require('http');
const [, , listen, ...ports] = process.argv;
let next = 0;
http.createServer((cReq, cRes) => {
  const port = +ports[next++ % ports.length];
  const up = http.request({ host: '127.0.0.1', port, method: cReq.method, path: cReq.url, headers: cReq.headers }, (uRes) => { cRes.writeHead(uRes.statusCode, uRes.headers); uRes.pipe(cRes); });
  up.on('error', () => { cRes.writeHead(502); cRes.end('bad gateway'); });
  cReq.pipe(up);
}).listen(+listen, '127.0.0.1', () => console.log(`proxy on ${listen} -> ${ports.join(',')}`));
