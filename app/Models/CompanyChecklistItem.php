<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyChecklistItem extends Model
{
    use HasFactory;

    protected $table = 'company_checklist_items';

    protected $fillable = ['employee_id', 'kind', 'title', 'position', 'done_at', 'done_by'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    /**
     * The steps a new checklist starts with. HR can add to either.
     *
     * @var array<string, list<string>>
     */
    public const TEMPLATES = [
        'joining' => ['Signed offer letter received', 'Identity and bank documents collected', 'Login invitation sent', 'Role and permissions assigned', 'Laptop and accessories issued', 'Salary added to payroll', 'Manager introduction and first-week plan'],
        'exit' => ['Resignation or termination recorded', 'Work handed over', 'Company equipment returned', 'Login and access removed', 'Pending claims and leave settled', 'Final salary processed', 'Relieving letter issued'],
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(CompanyEmployee::class, 'employee_id');
    }
}
