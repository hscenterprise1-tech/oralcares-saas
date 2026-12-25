<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\CompanyDashboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CompanyDashboardController extends Controller
{
    public function __construct(
        protected CompanyDashboardService $dashboard
    ) {}

    /**
     * The Company portal's home: what the business is doing, and what needs a
     * person today. Every block is read from the page it links to.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('Company/Dashboard', [
            'dashboard' => $this->dashboard->build(
                $request->user(),
                (string) $request->input('period', 'month'),
                is_string($request->input('from')) ? $request->input('from') : null,
                is_string($request->input('to')) ? $request->input('to') : null,
            ),
        ]);
    }
}
