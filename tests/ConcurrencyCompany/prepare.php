<?php

/*
 * Prepare the isolated Company Finance race database:
 *
 *   php tests/ConcurrencyCompany/prepare.php
 *
 * Signed in as its restricted account, it checks the server and migrates the (already created,
 * empty) `oralcares_company_finance_race` database after the guard passes. It never drops or
 * resets anything.
 */

use Illuminate\Contracts\Console\Kernel;
use Tests\ConcurrencyCompany\Support\RaceDatabase;

require __DIR__.'/environment.php';
require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$console = $app->make(Kernel::class);
$console->bootstrap();

RaceDatabase::assertIsolated();
echo 'guard passed: '.RaceDatabase::DATABASE.' as '.RaceDatabase::ACCOUNT."\n";

$status = $console->call('migrate', ['--force' => true]);
echo $console->output();
exit($status);
