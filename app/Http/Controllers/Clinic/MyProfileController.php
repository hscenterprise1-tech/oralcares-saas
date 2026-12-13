<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Services\ClinicContext;
use App\Services\Staff\StaffProfileView;
use App\Support\ClinicFrontend;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "My profile": the signed-in member's own staff record, read-only. It is always the caller's own record (there is
 * no id to change), so one member can never open another's; changing these details stays with the clinic admin.
 */
class MyProfileController extends Controller
{
    public function __construct(protected ClinicContext $context, protected StaffProfileView $profiles) {}

    public function show(): Response
    {
        $me = $this->context->currentEmployee();
        abort_if($me === null, 404);
        $link = fn (string $route) => ClinicFrontend::available($route) ? route($route) : null;

        return Inertia::render('ClinicPortal/MyProfile/Show', $this->profiles->own($me) + [
            'links' => ['leave' => $link('clinic.leave.index'), 'attendance' => $link('clinic.attendance.index')],
        ]);
    }
}
