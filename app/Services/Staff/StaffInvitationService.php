<?php

namespace App\Services\Staff;

use App\ClinicRole;
use App\Exceptions\ResourceLimitExceededException;
use App\Mail\StaffInvitationMail;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicEmployeeInvitation;
use App\Models\User;
use App\Services\ResourceLimitService;
use App\Services\Security\SecurityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Issues a staff invitation and emails the signed link.
 *
 * The invitation carries its context through the staff record it points
 * at: the clinic, branch placements, roles to grant, staff type, and who
 * invited them. Only the sha256 of the token is stored; a new invitation
 * revokes any earlier pending one for the same person.
 */
class StaffInvitationService
{
    public const VALID_DAYS = 3;

    public function __construct(protected SecurityAudit $audit) {}

    /**
     * Whether the plan has room for one more login of this kind: the
     * role-specific cap first (doctor or staff), then the overall ceiling.
     * An admin sending an invitation gets the plan's own message; an
     * invitee mid-signup can add no seats, so they are pointed back at
     * whoever invited them. Early feedback only: the seat itself is taken,
     * under the clinic's lock, when the invitation is accepted.
     *
     * @param  'admin'|'invitee'  $audience
     * @return string|null An error message if a limit is reached, else null.
     */
    public function seatError(Clinic $clinic, bool $asDoctor, string $audience = 'admin'): ?string
    {
        $limits = app(ResourceLimitService::class);
        $limitType = $asDoctor ? 'doctor' : 'staff';

        try {
            if ($asDoctor) {
                $limits->enforceDoctorLimit($clinic);
            } else {
                $limits->enforceStaffLimit($clinic);
            }

            $limitType = 'seat';
            $limits->enforceUserLimit($clinic);
        } catch (ResourceLimitExceededException $e) {
            if ($audience === 'invitee') {
                return "This clinic has reached its plan's {$limitType} limit. You haven't been added yet — contact the clinic admin who invited you.";
            }

            return $e->getMessage();
        }

        return null;
    }

    /**
     * A login with no role can open nothing, so a manager is stopped before
     * inviting someone who has none, with what to do about it.
     *
     * @return string|null An error message when the person holds no clinic role, else null.
     */
    public function roleError(ClinicEmployee $employee): ?string
    {
        $holds = $employee->roles()->pluck('name')->intersect(ClinicRole::values())->isNotEmpty();

        return $holds ? null : "{$employee->name} has no role yet, so a login would open nothing. Edit their staff record, choose a role, then invite them.";
    }

    /**
     * @return array{invitation: ClinicEmployeeInvitation, url: string}
     */
    public function invite(ClinicEmployee $employee, string $email, User $actor): array
    {
        $token = Str::random(60);

        $invitation = DB::transaction(function () use ($employee, $email, $actor, $token) {
            ClinicEmployeeInvitation::withoutGlobalScopes()
                ->where('clinic_id', $employee->clinic_id)
                ->where('clinic_employee_id', $employee->id)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            return ClinicEmployeeInvitation::create([
                'clinic_id' => $employee->clinic_id,
                'clinic_employee_id' => $employee->id,
                'email' => $email,
                'token' => hash('sha256', $token),
                'expires_at' => now()->addDays(self::VALID_DAYS),
                'created_by' => $actor->id,
            ]);
        });

        $url = URL::temporarySignedRoute('clinic.invitation.accept', now()->addDays(self::VALID_DAYS), ['token' => $token]);

        Mail::to($email)->send(new StaffInvitationMail($employee, $url, $actor->name));

        $this->audit->record('invitation.created', $invitation, ['employee_id' => $employee->id], ['clinic_id' => $employee->clinic_id, 'actor_user_id' => $actor->id]);

        return ['invitation' => $invitation, 'url' => $url];
    }
}
