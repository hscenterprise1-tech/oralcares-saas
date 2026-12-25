// Load profile for the Command Center page. Throwaway QA server only (qa.localhost). Node >= 18.
const fs = require('fs');
const [, , base, email, password, profile, ...rest] = process.argv;
const args = Object.fromEntries(rest.map(a => a.replace(/^--/, '').split('=')));
const jar = new Map();
const cookieHeader = () => [...jar].map(([k, v]) => `${k}=${v}`).join('; ');
const absorb = res => { for (const c of (res.headers.getSetCookie?.() ?? [])) { const [kv] = c.split(';'); const i = kv.indexOf('='); jar.set(kv.slice(0, i), kv.slice(i + 1)); } };
const xsrf = () => decodeURIComponent(jar.get('XSRF-TOKEN') ?? '');
async function req(path, opts = {}) {
  const t = performance.now();
  const res = await fetch(base + path, { redirect: 'manual', ...opts, headers: { Host: 'qa.localhost:8123', Cookie: cookieHeader(), 'X-XSRF-TOKEN': xsrf(), ...(opts.headers ?? {}) } });
  const body = await res.text();
  absorb(res);
  return { status: res.status, ms: performance.now() - t, bytes: body.length, body };
}
const pct = (arr, p) => { const s = [...arr].sort((a, b) => a - b); return s[Math.min(s.length - 1, Math.ceil(p / 100 * s.length) - 1)]; };
const summary = (label, rows) => {
  const ms = rows.map(r => r.ms); const bad = rows.filter(r => r.status !== 200).length;
  return { label, requests: rows.length, non200: bad, p50: Math.round(pct(ms, 50)), p95: Math.round(pct(ms, 95)), p99: Math.round(pct(ms, 99)), max: Math.round(Math.max(...ms)), mean: Math.round(ms.reduce((a, b) => a + b, 0) / ms.length), kb: Math.round(rows[0].bytes / 1024) };
};
(async () => {
  await req('/login'); // session + XSRF cookies
  const login = await req('/login', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ email, password }) });
  if (![200, 204, 302, 303].includes(login.status)) { console.log('login failed', login.status, login.body.slice(0, 200)); process.exit(1); }
  const page = '/company/command-center?period=month';
  const probe = await req(page);
  if (probe.status !== 200) { console.log('page status', probe.status, probe.body.slice(0, 200)); process.exit(1); }
  const out = [{ label: "first page request after login (the probe)", status: probe.status, ms: Math.round(probe.ms) }];
  if (profile === 'sequential') {
    const n = +args.n || 200; const rows = [];
    for (let i = 0; i < n; i++) rows.push(await req(page));
    out.push(summary(`sequential x${n}`, rows));
  } else if (profile === 'concurrent') {
    const n = +args.n || 400, c = +args.c || 8; const rows = []; let next = 0;
    await Promise.all(Array.from({ length: c }, async () => { while (next < n) { next++; rows.push(await req(page)); } }));
    out.push(summary(`${c} at a time x${n}`, rows));
  } else if (profile === 'soak') {
    const seconds = +args.seconds || 300, gap = +args.gap || 1500; const end = Date.now() + seconds * 1000; const rows = [];
    while (Date.now() < end) { const r = await req(page); r.at = Date.now(); rows.push(r); await new Promise(r2 => setTimeout(r2, gap)); }
    out.push(summary(`soak ${seconds}s`, rows));
    fs.writeFileSync(args.out || 'soak.json', JSON.stringify(rows.map(r => ({ at: r.at, ms: Math.round(r.ms), status: r.status }))));
  } else if (profile === 'once') {
    const r = await req(args.path ? decodeURIComponent(args.path) : page);
    out.push({ label: args.label || 'once', status: r.status, ms: Math.round(r.ms), kb: Math.round(r.bytes / 1024) });
  }
  console.log(JSON.stringify(out));
})();
