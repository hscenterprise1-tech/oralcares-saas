<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyReview extends Model
{
    protected $fillable = ['employee_id', 'reviewer_id', 'period', 'rating', 'strengths', 'improvements', 'shared_at'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'shared_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(CompanyEmployee::class, 'employee_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
