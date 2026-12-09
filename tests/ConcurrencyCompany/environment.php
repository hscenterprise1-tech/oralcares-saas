<?php

/*
 * The environment of the Company Finance race tests: the PHPUnit run
 * (`phpunit.company-mysql.xml`) and every worker process it starts.
 *
 * It points every database connection at `oralcares_company_finance_race`, signed in as its own
 * restricted account (granted that one database and nothing else). The credentials live only in
 * the git-ignored `.env.concurrency.company`. This is separate from `tests/Concurrency`, whose
 * database is shared with the Clinic work, so neither can truncate the other's data.
 *
 * Fails closed: without the secrets file, or with a key missing, the process stops before Laravel
 * boots, so it can never fall back to `.env`'s database.
 */

$secretsFile = dirname(__DIR__, 2).'/.env.concurrency.company';

if (! is_file($secretsFile)) {
    fwrite(STDERR, "Company race tests: {$secretsFile} is missing. Refusing to run.\n");
    exit(78);
}

$secrets = [];
foreach (file($secretsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if (str_starts_with(trim($line), '#') || ! str_contains($line, '=')) {
        continue;
    }
    [$key, $value] = explode('=', $line, 2);
    $secrets[trim($key)] = trim($value);
}

foreach (['COMPANY_RACE_DB_USERNAME', 'COMPANY_RACE_DB_PASSWORD', 'COMPANY_RACE_DB_SERVER_UUID'] as $required) {
    if (($secrets[$required] ?? '') === '') {
        fwrite(STDERR, "Company race tests: {$required} is missing from .env.concurrency.company. Refusing to run.\n");
        exit(78);
    }
}

$database = 'oralcares_company_finance_race';
$values = [
    'APP_ENV' => 'testing',
    'APP_MAINTENANCE_DRIVER' => 'file',
    'BCRYPT_ROUNDS' => '4',
    'BROADCAST_CONNECTION' => 'null',
    'CACHE_STORE' => 'array',
    'MAIL_MAILER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'SESSION_DRIVER' => 'array',
    'PULSE_ENABLED' => 'false',
    'TELESCOPE_ENABLED' => 'false',
    'METRICS_DRIVER' => 'null',
    'NIGHTWATCH_ENABLED' => 'false',

    'DB_CONNECTION' => 'mysql',
    'DB_URL' => '',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3307',
    'DB_DATABASE' => $database,
    'DB_USERNAME' => $secrets['COMPANY_RACE_DB_USERNAME'],
    'DB_PASSWORD' => $secrets['COMPANY_RACE_DB_PASSWORD'],
    'DB_READ_HOST' => '',
    'DB_REPORTING_URL' => '',
    'DB_REPORTING_HOST' => '127.0.0.1',
    'DB_REPORTING_PORT' => '3307',
    'DB_REPORTING_DATABASE' => $database,
    'DB_REPORTING_USERNAME' => $secrets['COMPANY_RACE_DB_USERNAME'],
    'DB_REPORTING_PASSWORD' => $secrets['COMPANY_RACE_DB_PASSWORD'],

    'COMPANY_RACE_DB_SERVER_UUID' => $secrets['COMPANY_RACE_DB_SERVER_UUID'],
];

foreach ($values as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
