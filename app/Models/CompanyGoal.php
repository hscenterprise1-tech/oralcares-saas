<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyGoal extends Model
{
    protected $fillable = ['employee_id', 'title', 'metric', 'target', 'starts_on', 'due_on', 'progress', 'created_by'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'starts_on' => 'date', 'target' => 'integer', 'progress' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(CompanyEmployee::class, 'employee_id');
    }
}
