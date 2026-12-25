// Concurrency profiles for the Command Center page. Throwaway QA stack only (qa.localhost). Node >= 18.
//   node concurrency.cjs <base> <email> <password> <scenario> [--c=16] [--n=400] [--host=qa.localhost:8123] [--period=month]
// Scenarios:
//   warm   c clients share n page reads (figures already counted); latency and the state the page reported
//   cold   c clients read the page at the same instant with nothing counted; then they poll until the figures are ready
//   storm  c clients press Refresh at the same instant; reports how each was answered
const [, , base, email, password, scenario, ...rest] = process.argv;
const args = Object.fromEntries(rest.map((a) => a.replace(/^--/, '').split('=')));
const HOST = args.host || 'qa.localhost:8123';
const PERIOD = args.period || 'month';
const jar = new Map();
const cookieHeader = () => [...jar].map(([k, v]) => `${k}=${v}`).join('; ');
const absorb = (res) => { for (const c of res.headers.getSetCookie?.() ?? []) { const [kv] = c.split(';'); const i = kv.indexOf('='); jar.set(kv.slice(0, i), kv.slice(i + 1)); } };
const xsrf = () => decodeURIComponent(jar.get('XSRF-TOKEN') ?? '');

async function req(path, opts = {}) {
  const t = performance.now();
  const res = await fetch(base + path, { redirect: 'manual', ...opts, headers: { Host: HOST, Cookie: cookieHeader(), 'X-XSRF-TOKEN': xsrf(), ...(opts.headers ?? {}) } });
  const body = await res.text();
  absorb(res);
  return { status: res.status, ms: performance.now() - t, bytes: body.length, body };
}

const pct = (arr, p) => { const s = [...arr].sort((a, b) => a - b); return s.length ? s[Math.min(s.length - 1, Math.ceil((p / 100) * s.length) - 1)] : 0; };
const summary = (label, rows, seconds) => {
  const ms = rows.map((r) => r.ms);
  return { label, requests: rows.length, non200: rows.filter((r) => r.status !== 200).length, p50: Math.round(pct(ms, 50)), p95: Math.round(pct(ms, 95)), p99: Math.round(pct(ms, 99)), max: Math.round(Math.max(...ms)), mean: Math.round(ms.reduce((a, b) => a + b, 0) / ms.length), rps: seconds ? +(rows.length / seconds).toFixed(1) : undefined };
};
/** The figures state the page reported, read from the Inertia payload embedded in the page. */
const stateOf = (body) => { const m = body.match(/"figures":\{"state":"(\w+)"/); return m ? m[1] : 'unknown'; };
const pageUrl = () => `/company/command-center?period=${PERIOD}`;

(async () => {
  await req('/login');
  const login = await req('/login', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ email, password }) });
  if (![200, 204, 302, 303].includes(login.status)) { console.log('login failed', login.status); process.exit(1); }
  const c = +args.c || 8;
  const out = {};

  if (scenario === 'warm') {
    const n = +args.n || 400; const rows = []; let next = 0; const states = {};
    const started = performance.now();
    await Promise.all(Array.from({ length: c }, async () => { while (next < n) { next++; const r = await req(pageUrl()); rows.push(r); const s = stateOf(r.body); states[s] = (states[s] || 0) + 1; } }));
    Object.assign(out, summary(`warm ${c} at a time, ${n} reads`, rows, (performance.now() - started) / 1000), { states });
  } else if (scenario === 'cold') {
    const started = performance.now();
    const first = await Promise.all(Array.from({ length: c }, () => req(pageUrl())));
    const states = {}; first.forEach((r) => { const s = stateOf(r.body); states[s] = (states[s] || 0) + 1; });
    Object.assign(out, summary(`cold ${c} readers at the same instant`, first), { first_read_states: states });
    let ready = null;
    while (performance.now() - started < (+args.timeout || 240) * 1000) {
      const r = await req(pageUrl());
      if (stateOf(r.body) === 'ready') { ready = Math.round(performance.now() - started); break; }
      await new Promise((resolve) => setTimeout(resolve, 2000));
    }
    out.seconds_until_ready = ready === null ? null : +(ready / 1000).toFixed(1);
  } else if (scenario === 'storm') {
    const rows = await Promise.all(Array.from({ length: c }, () => req('/company/command-center/refresh', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ period: PERIOD }) })));
    const answers = {}; rows.forEach((r) => { answers[r.status] = (answers[r.status] || 0) + 1; });
    Object.assign(out, summary(`${c} Refresh presses at the same instant`, rows), { answers });
  }

  console.log(JSON.stringify(out));
})();
