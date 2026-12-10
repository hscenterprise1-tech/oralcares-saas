<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyIncentive extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id',
        'description',
        'amount',
        'awarded_date',
        'related_lead_id',
        'payroll_entry_id',
        'outside_payroll',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'awarded_date' => 'date',
            'outside_payroll' => 'boolean',
        ];
    }

    /** Not yet on any payslip, and due on one. */
    public function scopeAwaitingPayroll(Builder $query): Builder
    {
        return $query->whereNull('payroll_entry_id')->where('outside_payroll', false);
    }

    /** The payslip this award is paid on. */
    public function payrollEntry(): BelongsTo
    {
        return $this->belongsTo(PayrollEntry::class, 'payroll_entry_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(CompanyEmployee::class, 'employee_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'related_lead_id');
    }
}
