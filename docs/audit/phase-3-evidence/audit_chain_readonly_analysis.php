<?php
// READ-ONLY: SELECTs only. Recomputes each audit row's HMAC with the application's own hashFor().
use App\Services\Security\SecurityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

$audit = app(SecurityAudit::class);
$rows = DB::table('security_audit_logs')->orderBy('id')->get();
$prevEntry = null;
$out = [];
foreach ($rows as $r) {
    $ctx = $r->context === null ? null : json_decode($r->context, true);
    $make = fn (string $tz) => [
        'event' => $r->event, 'actor_user_id' => $r->actor_user_id, 'clinic_id' => $r->clinic_id, 'branch_id' => $r->branch_id,
        'subject_type' => $r->subject_type, 'subject_id' => $r->subject_id, 'ip_address' => $r->ip_address,
        'user_agent' => $r->user_agent, 'request_id' => $r->request_id, 'context' => $ctx,
        'occurred_at' => CarbonImmutable::parse($r->occurred_at, $tz),
    ];
    $asApp = hash_equals($audit->hashFor($make(config('app.timezone')), $r->prev_hash), (string) $r->entry_hash);
    $asUtc = hash_equals($audit->hashFor($make('UTC'), $r->prev_hash), (string) $r->entry_hash);
    $link = $r->prev_hash === $prevEntry;
    $out[] = sprintf('%2d %-26s %s  link=%s  verifies_if_read_as_%s=%s  verifies_if_read_as_UTC=%s', $r->id, $r->event, $r->occurred_at, $link ? 'ok ' : 'BAD', config('app.timezone'), $asApp ? 'yes' : 'no ', $asUtc ? 'yes' : 'no ');
    $prevEntry = $r->entry_hash;
}
echo 'app.timezone='.config('app.timezone').' rows='.count($rows)."\n".implode("\n", $out)."\n";
