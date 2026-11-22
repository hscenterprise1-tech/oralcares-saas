<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Auth\CompanyTwoFactor;
use Illuminate\Console\Command;

class ResetCompanyTwoFactor extends Command
{
    /**
     * @var string
     */
    protected $signature = 'company:reset-two-factor {email : The company user who lost their authenticator and recovery codes}';

    /**
     * @var string
     */
    protected $description = 'Turn off two-factor authentication for a locked-out company user';

    public function handle(CompanyTwoFactor $twoFactor): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        if (! $twoFactor->isEnabled($user)) {
            $this->info('Two-factor authentication is not on for that user.');

            return self::SUCCESS;
        }

        $twoFactor->disable($user);
        $this->info("Two-factor authentication is off for {$user->email}. They can set it up again at sign-in.");

        return self::SUCCESS;
    }
}
