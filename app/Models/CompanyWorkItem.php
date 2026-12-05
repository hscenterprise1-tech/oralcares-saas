<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A piece of internal work for one employee. Sales follow-ups stay in CRM tasks. */
class CompanyWorkItem extends Model
{
    public const PRIORITIES = ['low', 'normal', 'high'];

    protected $fillable = ['title', 'notes', 'assignee_id', 'created_by', 'priority', 'due_on', 'done_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_at' => 'datetime'];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(CompanyEmployee::class, 'assignee_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
