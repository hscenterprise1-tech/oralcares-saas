<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A clinic did something its setup checklist reads: accepted the owner
 * invitation, or finished or skipped a setup step.
 */
class ClinicSetupChanged
{
    use Dispatchable;

    public function __construct(public int $clinicId) {}
}
