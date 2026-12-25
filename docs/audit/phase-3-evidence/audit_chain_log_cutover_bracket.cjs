const fs = require('fs');
const files = ['2026-12-04', '2026-12-05', '2026-12-06'].map(d => `storage/logs/security-${d}.log`);
let lastUtc = null, firstIst = null, istBeforeUtc = 0, prev = null, lastSeenKind = null;
let transitions = [];
for (const f of files) {
  const lines = fs.readFileSync(f, 'utf8').split('\n');
  for (const l of lines) {
    if (!l.includes('local.INFO')) continue;
    const m = l.match(/"occurred_at":"([^"]+)"/); if (!m) continue;
    const at = m[1]; const kind = at.endsWith('+00:00') ? 'UTC' : at.endsWith('+05:30') ? 'IST' : 'other';
    if (kind === 'other') continue;
    if (kind === 'UTC') lastUtc = at; else if (!firstIst) firstIst = at;
    if (lastSeenKind && kind !== lastSeenKind) transitions.push(`${lastSeenKind}->${kind} at ${at} (line prefix ${l.slice(0, 21)})`);
    lastSeenKind = kind;
  }
}
console.log('last line stamped +00:00:', lastUtc);
console.log('first line stamped +05:30:', firstIst);
console.log('transitions between the two stamps, in file order:', transitions.length);
console.log(transitions.slice(0, 8).join('\n'));
