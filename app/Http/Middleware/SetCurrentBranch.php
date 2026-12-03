<?php

namespace App\Http\Middleware;

use App\Services\ClinicContext;
use App\Services\CompanyRoleService;
use App\Support\CrmPermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentBranch
{
    public function __construct(protected ClinicContext $clinicContext) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->clinicContext->hasBranch()) {
            setPermissionsTeamId($this->clinicContext->branch()->id);
        } elseif (($user = $request->user()) && CrmPermissions::isCompanyPortalUser($user)) {
            /*
             * Company staff have no branch. Without a team here, none of the
             * roles they were given resolved and every page refused them.
             */
            setPermissionsTeamId(CompanyRoleService::TEAM);
        }

        return $next($request);
    }
}
