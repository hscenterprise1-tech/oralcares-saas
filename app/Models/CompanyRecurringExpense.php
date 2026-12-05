<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class CompanyRecurringExpense extends Model
{
    /** @var array<string, int> months between two bills */
    public const FREQUENCIES = ['monthly' => 1, 'quarterly' => 3, 'yearly' => 12];

    protected $fillable = ['vendor_id', 'description', 'category', 'amount', 'tax_amount', 'frequency', 'next_due_on', 'anchor_day', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'next_due_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(CompanyVendor::class, 'vendor_id');
    }

    /** Counted from the anchor day, so the 31st does not drift to the 28th for good. */
    public function dateAfter(Carbon $from): Carbon
    {
        $next = $from->copy()->startOfMonth()->addMonths(self::FREQUENCIES[$this->frequency]);

        return $next->setDay(min($this->anchor_day, $next->daysInMonth));
    }
}
