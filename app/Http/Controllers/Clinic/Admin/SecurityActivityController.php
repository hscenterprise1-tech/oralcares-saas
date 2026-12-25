<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Controller;
use App\Services\ClinicContext;
use App\Services\Staff\SecurityActivity;
use App\Services\Staff\TeamLinks;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The security trail of the team: role, branch and status changes, invitations,
 * sign-outs, lockouts and password changes, with who did each and to whom.
 * Behind `staff.manage`; a manager limited to some branches sees only the
 * people at those branches.
 */
class SecurityActivityController extends Controller
{
    public function __construct(protected ClinicContext $context, protected SecurityActivity $activity) {}

    public function index(Request $request): Response
    {
        $group = $request->string('type')->toString() ?: null;
        $search = trim($request->string('q')->toString()) ?: null;

        return Inertia::render('ClinicPortal/Staff/SecurityActivity', [
            ...$this->activity->recent($this->context->clinic(), $this->context->membership(), $group, $search),
            'filters' => ['type' => $group ?? '', 'q' => $search ?? ''],
            'links' => TeamLinks::tabs(),
        ]);
    }
}
