<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

class CommercialPayment extends Model
{
    /** Money handed back to the customer. */
    public const TYPE_REFUND = 'refund';

    /** A tax document that reduces what an invoice is worth. It moves no money. */
    public const TYPE_CREDIT_NOTE = 'credit_note';

    protected $fillable = [
        'clinic_id',
        'commercial_invoice_id',
        'payment_id',
        'reverses_id',
        'amount',
        'payment_method',
        'payment_type',
        'transaction_reference',
        'reason',
        'recorded_by',
        'receipt_number',
        'document_number',
        'paid_at',
    ];

    /** Cancels a payment that was recorded in error. */
    public const TYPE_VOID = 'void';

    /**
     * What to sum to get money actually collected.
     *
     * Every row used to be an inflow, so each report summed `amount`. Once a
     * refund can be recorded that overstates collections by every rupee handed
     * back, and a credit note — which moves no money — would add itself on top.
     * Inflows count, refunds subtract, credit notes are neither.
     */
    public static function netExpression(): Expression
    {
        return DB::raw("CASE payment_type WHEN 'refund' THEN -amount WHEN 'void' THEN -amount WHEN 'credit_note' THEN 0 ELSE amount END");
    }

    /** Money coming in: everything except a reversal and a payment since voided. */
    public function scopeInflows(Builder $query): Builder
    {
        return $query->whereNotIn('payment_type', [self::TYPE_REFUND, self::TYPE_CREDIT_NOTE, self::TYPE_VOID])
            ->whereDoesntHave('reversal');
    }

    /** The row this one voids, on a void entry. */
    public function reversed(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    /** The row that voided this one, if it was voided. */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
        ];
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    /**
     * The invoice this payment settles.
     *
     * Both names resolve to the same relation: FinanceWorkspaceService and the
     * Payments page have always eager-loaded `commercialInvoice`, which did not
     * exist, so the Finance payments query threw a RelationNotFoundException
     * before it could return a row. Kept as an alias rather than renamed so
     * existing `invoice()` callers keep working.
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CommercialInvoice::class, 'commercial_invoice_id');
    }

    public function commercialInvoice(): BelongsTo
    {
        return $this->invoice();
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }
}
