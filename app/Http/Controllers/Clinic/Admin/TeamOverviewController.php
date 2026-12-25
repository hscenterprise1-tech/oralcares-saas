<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Controller;
use App\Services\ClinicContext;
use App\Services\Staff\TeamLinks;
use App\Services\Staff\TeamOverview;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The team dashboard and the doctor directory. Read-only, behind `staff.manage`.
 */
class TeamOverviewController extends Controller
{
    public function __construct(
        protected ClinicContext $context,
        protected TeamOverview $overview,
    ) {}

    public function dashboard(): Response
    {
        return Inertia::render('ClinicPortal/Staff/Overview', $this->overview->dashboard($this->context->clinic(), $this->context->membership()) + [
            'links' => $this->links(),
        ]);
    }

    public function doctors(): Response
    {
        return Inertia::render('ClinicPortal/Staff/Doctors', $this->overview->doctors($this->context->clinic(), $this->context->membership()) + [
            'links' => $this->links() + ['show' => route('admin.employees.show', ['employee' => '__ID__']), 'create' => route('admin.employees.create')],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function links(): array
    {
        return [
            ...TeamLinks::tabs(),
            'create' => route('admin.employees.create'),
            'documents' => route('admin.staff-documents.settings'),
        ];
    }
}
