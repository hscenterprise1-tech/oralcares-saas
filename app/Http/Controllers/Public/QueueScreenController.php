<?php

namespace App\Http\Controllers\Public;

use App\BranchStatus;
use App\ClinicStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Clinic;
use App\Services\Reception\QueueScreen;
use Inertia\Inertia;
use Inertia\Response;

/** The waiting-room TV (`QueueScreen`). The route's signature is what lets it in. */
class QueueScreenController extends Controller
{
    public function show(int $branch, QueueScreen $screen): Response
    {
        $branch = Branch::query()->withoutGlobalScopes()->where('status', BranchStatus::Active)->findOrFail($branch);
        $clinic = Clinic::query()->where('status', ClinicStatus::Active)->findOrFail($branch->clinic_id);

        return Inertia::render('Public/QueueScreen', [
            'clinic' => $clinic->name,
            'branch' => $branch->display_name ?: $branch->name,
            'screen' => fn () => $screen->today($clinic, $branch),
        ]);
    }
}
