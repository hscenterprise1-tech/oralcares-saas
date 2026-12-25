<?php

namespace App\Console\Commands;

use App\Services\Security\AuditChainVerifier;
use Illuminate\Console\Command;

/**
 * Walks `security_audit_logs` in order and recomputes every entry's HMAC from
 * its content and its predecessor's hash. A row edited, deleted or inserted
 * out of band breaks the chain at that point. It reports every entry that no
 * longer verifies, says whether the link or the content failed, and says when a
 * failure is explained by the application's clock zone having changed rather
 * than by an edit. Rows written before the chain existed (no `entry_hash`) are
 * reported as unchained, not as tampered.
 *
 * It only reads: no hash is rewritten and no row is touched. `--json` prints the
 * same facts as a report.
 */
class VerifyAuditChain extends Command
{
    protected $signature = 'security:verify-audit-chain
        {--utc-until-id= : Entries up to this id were written while the application kept UTC; read their stored time as UTC (default: SECURITY_AUDIT_UTC_UNTIL_ID)}
        {--json : Print the full integrity report as JSON}';

    protected $description = 'Verify the tamper-evident hash chain of the security audit trail (read-only)';

    public function handle(AuditChainVerifier $verifier): int
    {
        $boundary = $this->option('utc-until-id') ?? config('security.audit.utc_until_id');
        $boundary = $boundary === null || $boundary === '' ? null : (int) $boundary;

        $report = $verifier->verify($boundary);

        if ($this->option('json')) {
            $this->line((string) json_encode($report + ['generated_at' => now()->toIso8601String()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $report['intact'] ? self::SUCCESS : self::FAILURE;
        }

        if ($report['intact']) {
            $this->info("Audit chain intact: {$report['checked']} entries verified"
                .($report['legacy_utc'] ? ", {$report['legacy_utc']} of them read as UTC up to id {$report['utc_until_id']}, as declared" : '')
                .($report['unchained'] ? ", {$report['unchained']} older unchained entries skipped" : '').'.');

            return self::SUCCESS;
        }

        $first = $report['failures'][0];
        $this->error("Chain broken at security_audit_logs.id = {$first['id']} ({$first['event']}). Entries from here on cannot be trusted.");

        foreach ($report['failures'] as $failure) {
            $this->line("  id {$failure['id']} ({$failure['event']}): {$failure['class']} — {$failure['note']}");
        }

        $this->line("{$report['failed']} of {$report['checked']} entries fail (".collect($report['by_class'])->filter()->map(fn (int $n, string $class) => "{$n} {$class}")->implode(', ').'); the rest verify.');

        if ($report['suggested_utc_until_id'] !== null) {
            $this->warn("Every failure is of the clock-zone kind and they are the first entries of the chain. If the shipped security log confirms they were written while the application kept UTC, declare it with SECURITY_AUDIT_UTC_UNTIL_ID={$report['suggested_utc_until_id']}. Nothing is rewritten.");
        }

        return self::FAILURE;
    }
}
