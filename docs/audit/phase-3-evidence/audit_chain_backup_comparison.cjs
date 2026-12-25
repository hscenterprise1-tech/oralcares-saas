const fs = require('fs');
const dir = 'C:/Projects/oralcares-backups/';
const dev = fs.readFileSync(process.argv[2], 'utf8').trim().split('\n').map(l => { const [id, event, at, prev, entry] = l.split('\t'); return { id: +id, event, at, prev, entry }; });
const devById = new Map(dev.map(r => [r.id, r]));
const files = fs.readdirSync(dir).filter(f => f.endsWith('.sql')).sort();
for (const f of files) {
  const text = fs.readFileSync(dir + f, 'utf8');
  const lines = text.split('\n').filter(l => l.startsWith('INSERT INTO `security_audit_logs`'));
  const rows = [];
  const re = /\((\d+),'([a-z_.]+)',.*?,'(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)',(NULL|'[0-9a-f]{64}'),'([0-9a-f]{64})'\)/g;
  for (const l of lines) { let m; while ((m = re.exec(l))) rows.push({ id: +m[1], event: m[2], at: new Date(Date.parse(m[3].replace(' ','T')+'Z')+330*60000).toISOString().slice(0,19).replace('T',' '), prev: m[4].replace(/'/g, ''), entry: m[5] }); }
  let same = 0, differ = [], notInDev = 0;
  for (const r of rows) { const d = devById.get(r.id); if (!d) { notInDev++; continue; } (d.entry === r.entry && d.prev === r.prev && d.at === r.at && d.event === r.event) ? same++ : differ.push(r.id); }
  console.log(f.padEnd(70), 'rows=' + String(rows.length).padStart(3), 'max_id=' + String(Math.max(0, ...rows.map(r => r.id))).padStart(3), 'identical_to_dev=' + same, 'differ=[' + differ + ']', 'only_in_backup=' + notInDev);
}
