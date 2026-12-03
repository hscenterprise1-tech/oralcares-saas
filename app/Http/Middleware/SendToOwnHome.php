<?php

namespace App\Http\Middleware;

use App\Support\Company\CompanyHome;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The company logo, error pages and old bookmarks all point at the executive
 * dashboard. Somebody whose job starts elsewhere is taken there instead of
 * being refused.
 */
class SendToOwnHome
{
    public function __construct(protected CompanyHome $home) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->can('view executive dashboard')) {
            return redirect()->to($this->home->url($user));
        }

        return $next($request);
    }
}
