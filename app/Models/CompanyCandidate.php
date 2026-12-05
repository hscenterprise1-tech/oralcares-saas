<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyCandidate extends Model
{
    use HasFactory;

    protected $table = 'company_candidates';

    protected $fillable = ['job_opening_id', 'name', 'email', 'phone', 'stage', 'next_step_on', 'notes'];

    protected function casts(): array
    {
        return ['next_step_on' => 'date'];
    }

    /** @var list<string> */
    public const STAGES = ['applied', 'screening', 'interview', 'offer', 'hired', 'rejected'];

    public function opening(): BelongsTo
    {
        return $this->belongsTo(CompanyJobOpening::class, 'job_opening_id');
    }
}
