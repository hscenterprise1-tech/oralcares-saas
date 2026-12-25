<?php

namespace App\Http\Middleware;

use App\ClinicPermission;
use App\Exceptions\OwnerModeRequired;
use App\Services\ClinicContext;
use App\Services\OwnerMode\OwnerMode;
use App\Services\Security\SecurityAudit;
use App\Services\Staff\ClinicRolePermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `clinic_permission:settings.manage` — refuses the request unless the user
 * holds that clinic permission in the active clinic/branch (owners with the
 * owner's privileges and master admins always pass, see
 * `User::hasClinicPermission()`).
 *
 * A doctor-owner in Doctor Mode who asks for something only the owner holds
 * is offered Owner Mode (`OwnerModeRequired`, nothing executed) rather than a
 * plain refusal: entering it is theirs to choose.
 */
class EnsureClinicPermission
{
    public function __construct(
        protected OwnerMode $ownerMode,
        protected ClinicContext $clinicContext,
        protected SecurityAudit $audit,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        // A permission that belongs to a care the clinic does not practise (physiotherapy, in a
        // dental-only clinic) is not available there to anyone, however a role came to hold it.
        if (in_array($permission, ClinicRolePermissions::PHYSIO_ONLY, true)
            && in_array($permission, ClinicRolePermissions::hiddenFor($this->clinicContext->clinic()), true)) {
            abort(403, 'This is not part of the care your clinic provides.');
        }

        if ($request->user()?->hasClinicPermission(ClinicPermission::from($permission)) ?? false) {
            return $next($request);
        }

        if ($this->ownerMode->isDoctorOwner() && ! $this->ownerMode->authorized()) {
            // Recorded as any owner refusal is (`OwnerMode::requireForSensitiveAction`).
            $this->audit->record('owner_mode.action_refused', $this->clinicContext->membership(), [
                'action' => $request->route()?->getName() ?? $permission, 'permission' => $permission, 'tier' => OwnerMode::STANDARD, 'reason' => 'owner_mode_inactive',
            ]);

            throw OwnerModeRequired::inactive(OwnerMode::ACTION_REFUSAL);
        }

        abort(403, 'You do not have permission to do this.');
    }
}
