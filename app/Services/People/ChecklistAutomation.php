<?php

namespace App\Services\People;

use App\ExpenseStatus;
use App\Models\CompanyAsset;
use App\Models\CompanyChecklistItem;
use App\Models\CompanyEmployee;
use App\Models\CompanyEmployeeDocument;
use App\Models\CompanyExpense;
use App\Models\EmployeeCompensation;
use App\Services\CompanyRoleService;

/**
 * Starts the joining and exit checklists and ticks the steps the records
 * already prove. It only ever ticks: a step HR ticked stays, and a step with
 * nothing to prove it waits for a person.
 */
class ChecklistAutomation
{
    private const NEW_JOINER_DAYS = 60;

    public function sync(CompanyEmployee $employee): void
    {
        $leaving = $employee->employment_status->value === 'resigned';
        $joining = ! $leaving && $employee->joining_date !== null
            && $employee->joining_date->gte(now()->subDays(self::NEW_JOINER_DAYS)->startOfDay());

        if ($joining) {
            $this->start($employee, 'joining');
        }

        if ($leaving) {
            $this->start($employee, 'exit');
        }

        $open = CompanyChecklistItem::where('employee_id', $employee->id)->whereNull('done_at')->get();

        foreach ($open as $item) {
            if ($this->proven($employee, $item)) {
                $item->update(['done_at' => now()]);
            }
        }
    }

    private function start(CompanyEmployee $employee, string $kind): void
    {
        if (CompanyChecklistItem::where('employee_id', $employee->id)->where('kind', $kind)->exists()) {
            return;
        }

        foreach (CompanyChecklistItem::TEMPLATES[$kind] as $position => $title) {
            CompanyChecklistItem::create(['employee_id' => $employee->id, 'kind' => $kind, 'title' => $title, 'position' => $position]);
        }
    }

    private function proven(CompanyEmployee $employee, CompanyChecklistItem $item): bool
    {
        $document = fn (string $category): bool => CompanyEmployeeDocument::where('employee_id', $employee->id)->where('category', $category)->exists();

        return match ($item->title) {
            'Signed offer letter received' => $document('offer_letter'),
            'Identity and bank documents collected' => $document('identity') && $document('bank'),
            'Login invitation sent' => $employee->invitations()->exists(),
            'Role and permissions assigned' => $this->hasRole($employee),
            'Laptop and accessories issued' => CompanyAsset::where('employee_id', $employee->id)->where('category', 'laptop')->exists(),
            'Salary added to payroll' => EmployeeCompensation::where('employee_id', $employee->id)->exists(),
            'Resignation or termination recorded' => $employee->employment_status->value === 'resigned',
            'Company equipment returned' => ! CompanyAsset::where('employee_id', $employee->id)->exists(),
            'Pending claims and leave settled' => ! CompanyExpense::where('submitted_by', $employee->user_id)->whereNotIn('status', [ExpenseStatus::Paid->value, ExpenseStatus::Rejected->value])->exists()
                && ! $employee->leaveRequests()->where('status', 'pending')->exists(),
            default => false,
        };
    }

    private function hasRole(CompanyEmployee $employee): bool
    {
        if ($employee->user === null) {
            return false;
        }

        setPermissionsTeamId(CompanyRoleService::TEAM);

        return $employee->user->roles()->exists();
    }
}
