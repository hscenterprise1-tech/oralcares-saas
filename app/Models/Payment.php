<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

class Payment extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = [
        'metadata' => 'array',
        'voided_at' => 'datetime',
    ];

    /** What was received, and against what, is never rewritten once settled. */
    private const FIXED_ONCE_SETTLED = ['amount', 'currency', 'lead_id', 'company_quotation_id', 'transaction_id'];

    protected static function booted(): void
    {
        static::updating(function (Payment $payment) {
            if (in_array($payment->getOriginal('status'), ['successful', 'voided'], true)
                && $payment->isDirty(self::FIXED_ONCE_SETTLED)) {
                throw new LogicException('A settled payment cannot be changed. Void it and record it again.');
            }
        });

        static::deleting(function (Payment $payment) {
            if (in_array($payment->status, ['successful', 'voided'], true)) {
                throw new LogicException('A settled payment cannot be deleted. Void it instead.');
            }
        });
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * The legacy commercial document this settled, if any.
     *
     * Historical only. Money attaches to a quotation now; this survives so the
     * rows raised under the old agreement flow stay readable.
     */
    public function document()
    {
        return $this->belongsTo(CommercialDocument::class, 'commercial_document_id');
    }

    /** The quotation this payment settles. */
    public function quotation()
    {
        return $this->belongsTo(CompanyQuotation::class, 'company_quotation_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * The Finance ledger entry mirroring this payment. Written by
     * CommercialLedgerService once the payment settles.
     */
    public function ledgerEntry()
    {
        return $this->hasOne(CommercialPayment::class, 'payment_id');
    }
}
