<?php

namespace App\Console\Commands;

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyQuotation;
use App\Models\Payment;
use App\Services\Security\SecurityAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Put part payments recorded before the fix onto their invoices.
 *
 * Reports only, unless `--apply`. A row is moved only when its own payment
 * names a quotation that has exactly one invoice; anything else is listed and
 * left alone. Amounts, dates and references are never changed. `--apply` writes
 * the row ids it moved to a file that `--rollback` reads back.
 */
class FinanceAttributePayments extends Command
{
    protected $signature = 'finance:attribute-payments
        {--apply : Move the proposed rows onto their invoices}
        {--rollback= : Take the rows listed in this file off their invoices again}';

    protected $description = 'Preview (or apply) the linking of unattributed part payments to their invoices';

    public function handle(SecurityAudit $audit): int
    {
        if ($file = $this->option('rollback')) {
            return $this->rollBack($file, $audit);
        }

        $rows = CommercialPayment::query()->inflows()->whereNull('commercial_invoice_id')->with('payment')->orderBy('id')->get();
        $quotationIds = $rows->pluck('payment.company_quotation_id')->filter()->unique();
        $invoices = CommercialInvoice::query()->whereIn('company_quotation_id', $quotationIds)->get()->groupBy('company_quotation_id');

        $proposed = collect();
        $waiting = collect();
        $unidentified = collect();
        $ambiguous = collect();

        foreach ($rows as $row) {
            $quotationId = $row->payment?->company_quotation_id;
            $found = $quotationId ? ($invoices[$quotationId] ?? collect()) : collect();

            match (true) {
                ! $quotationId => $unidentified->push($row),
                $found->count() > 1 => $ambiguous->push($row),
                $found->isEmpty() => $waiting->push($row),
                $row->payment->status !== 'successful' => $ambiguous->push($row),
                default => $proposed->push([$row, $found->first()]),
            };
        }

        $this->summary('Proposed to link', $proposed->map(fn (array $pair) => $pair[0]));
        $this->summary('Part paid, no invoice yet (correct as they are)', $waiting);
        $this->summary('Unidentified: no quotation (left alone)', $unidentified);
        $this->summary('Ambiguous (left alone)', $ambiguous);

        $this->table(['Ledger row', 'Amount', 'Reference', 'Invoice'], $proposed->map(fn (array $pair) => [
            $pair[0]->id, $pair[0]->amount, $pair[0]->transaction_reference ?? '-', $pair[1]->invoice_number,
        ])->all());

        $this->table(['Invoice', 'Value', 'Paid on it now', 'Paid on it after'], $proposed
            ->groupBy(fn (array $pair) => $pair[1]->id)
            ->map(function (Collection $pairs) {
                $invoice = $pairs->first()[1];
                $before = (float) $invoice->payments()->sum(CommercialPayment::netExpression());

                return [$invoice->invoice_number, $invoice->final_amount, number_format($before, 2, '.', ''), number_format($before + $pairs->sum(fn (array $pair) => (float) $pair[0]->amount), 2, '.', '')];
            })->values()->all());

        $this->reportOtherProblems();

        if (! $this->option('apply')) {
            $this->info('Preview only. Nothing was changed.');

            return self::SUCCESS;
        }

        $path = 'finance-repairs/attribution-'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($path, $proposed->map(fn (array $pair) => [
            'id' => $pair[0]->id, 'commercial_invoice_id' => $pair[1]->id, 'clinic_id_before' => $pair[0]->clinic_id,
        ])->values()->toJson());

        DB::transaction(function () use ($proposed, $audit) {
            foreach ($proposed as [$row, $invoice]) {
                $row->update(['commercial_invoice_id' => $invoice->id, 'clinic_id' => $row->clinic_id ?? $invoice->clinic_id]);
                $audit->record('finance.payment_attributed', $row, ['invoice' => $invoice->invoice_number, 'amount' => (float) $row->amount]);
            }
        });

        $this->info("Linked {$proposed->count()} rows. Rollback file: {$path}");

        return self::SUCCESS;
    }

    private function summary(string $label, Collection $rows): void
    {
        $this->line(sprintf('%s: %d rows, %s', $label, $rows->count(), number_format((float) $rows->sum('amount'), 2)));
    }

    /** Things no command should decide: listed for a person. */
    private function reportOtherProblems(): void
    {
        $duplicates = Payment::query()->where('status', 'successful')->whereNotNull('transaction_id')->where('transaction_id', '!=', '')
            ->selectRaw('LOWER(TRIM(transaction_id)) AS reference, COUNT(*) AS times, SUM(amount) AS total')
            ->groupByRaw('LOWER(TRIM(transaction_id))')->havingRaw('COUNT(*) > 1')->toBase()->get();

        $this->line("References recorded more than once: {$duplicates->count()}");
        $this->table(['Reference', 'Times', 'Total'], $duplicates->map(fn ($row) => [$row->reference, $row->times, $row->total])->all());

        $overpaid = CompanyQuotation::query()->withoutGlobalScopes()
            ->whereRaw('(SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.company_quotation_id = company_quotations.id AND p.status = ? AND p.deleted_at IS NULL) - grand_total > 0.01', ['successful'])
            ->get(['id', 'quotation_number', 'grand_total']);

        $this->line("Bills with more received than asked: {$overpaid->count()}");
        $this->table(['Quotation', 'Asked', 'Received'], $overpaid->map(fn (CompanyQuotation $quotation) => [
            $quotation->quotation_number,
            $quotation->grand_total,
            Payment::query()->where('company_quotation_id', $quotation->id)->where('status', 'successful')->sum('amount'),
        ])->all());
    }

    private function rollBack(string $file, SecurityAudit $audit): int
    {
        if (! Storage::disk('local')->exists($file)) {
            $this->error("No such file: {$file}");

            return self::FAILURE;
        }

        $moved = json_decode((string) Storage::disk('local')->get($file), true);

        DB::transaction(function () use ($moved, $audit) {
            foreach ($moved as $entry) {
                $row = CommercialPayment::query()->whereKey($entry['id'])->where('commercial_invoice_id', $entry['commercial_invoice_id'])->first();

                if ($row) {
                    $row->update(['commercial_invoice_id' => null, 'clinic_id' => $entry['clinic_id_before']]);
                    $audit->record('finance.payment_attribution_rolled_back', $row, ['amount' => (float) $row->amount]);
                }
            }
        });

        $this->info('Rolled back '.count($moved).' rows.');

        return self::SUCCESS;
    }
}
