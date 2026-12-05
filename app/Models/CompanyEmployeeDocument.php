<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyEmployeeDocument extends Model
{
    use HasFactory;

    protected $table = 'company_employee_documents';

    protected $fillable = ['employee_id', 'title', 'category', 'file_path', 'file_name', 'file_size', 'expires_on', 'uploaded_by'];

    protected function casts(): array
    {
        return ['expires_on' => 'date', 'file_size' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(CompanyEmployee::class, 'employee_id');
    }

    /** @var list<string> */
    public const CATEGORIES = ['offer_letter', 'contract', 'identity', 'bank', 'education', 'policy', 'other'];
}
