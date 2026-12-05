<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompanyJobOpening extends Model
{
    use HasFactory;

    protected $table = 'company_job_openings';

    protected $fillable = ['title', 'department_id', 'positions', 'status', 'description'];

    protected function casts(): array
    {
        return ['positions' => 'integer'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(CompanyDepartment::class, 'department_id');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(CompanyCandidate::class, 'job_opening_id');
    }
}
