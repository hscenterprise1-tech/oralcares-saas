<?php

namespace App\Http\Controllers;

use App\UserType;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class NotificationViewController extends Controller
{
    /**
     * The reader's own notifications.
     *
     * Company users get the Company shell; everyone else keeps the Blade page
     * they have always had. The list itself is read from the shared
     * notification API in both cases.
     */
    public function index(Request $request): View|Response
    {
        if ($this->usesCompanyShell($request)) {
            return Inertia::render('Company/Account/Notifications');
        }

        return view('notifications.index');
    }

    public function preferences(Request $request): View|Response
    {
        if ($this->usesCompanyShell($request)) {
            return Inertia::render('Company/Account/NotificationPreferences');
        }

        return view('notifications.preferences');
    }

    private function usesCompanyShell(Request $request): bool
    {
        return in_array($request->user()?->user_type, [UserType::CompanyUser, UserType::MasterAdmin], true);
    }
}
