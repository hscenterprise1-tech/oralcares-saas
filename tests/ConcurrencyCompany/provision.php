<?php

/*
 * Create or destroy the isolated Company Finance race database. Local development only.
 *
 *   php tests/ConcurrencyCompany/provision.php create
 *   php tests/ConcurrencyCompany/provision.php destroy
 *
 * It signs in with the MySQL account in `.env` (a local administrator) and touches exactly two
 * things, both named below: the database `oralcares_company_finance_race` and the account
 * `oralcares_cfr@localhost`. It refuses to run unless `.env` points at a local server, never
 * accepts a database or account name from the command line, and never touches the database `.env`
 * itself uses.
 *
 * `create` writes the git-ignored `.env.concurrency.company` (random password, the server's
 * `@@server_uuid`), builds the schema by replaying the development database's `SHOW CREATE TABLE`
 * statements (structure only, no rows; a plain `migrate` is not used because the account cannot
 * create triggers and an old Clinic migration does not run on an empty database), and copies the
 * `migrations` rows. Then run `php tests/ConcurrencyCompany/prepare.php` to apply any newer
 * migration under the restricted account.
 */

const RACE_DATABASE = 'oralcares_company_finance_race';
const RACE_ACCOUNT = 'oralcares_cfr';

$command = $argv[1] ?? '';
if (! in_array($command, ['create', 'destroy'], true)) {
    fwrite(STDERR, "Usage: php tests/ConcurrencyCompany/provision.php create|destroy\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
$env = [];
foreach (file($root.'/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if (preg_match('/^(DB_\w+|APP_ENV)=(.*)$/', $line, $m)) {
        $env[$m[1]] = trim($m[2], " \"'");
    }
}

if (! in_array($env['DB_HOST'] ?? '', ['127.0.0.1', 'localhost'], true) || ($env['APP_ENV'] ?? '') !== 'local') {
    fwrite(STDERR, "STOP: .env is not a local development environment. Nothing was changed.\n");
    exit(1);
}

$source = $env['DB_DATABASE'] ?? '';
if ($source === '' || $source === RACE_DATABASE) {
    fwrite(STDERR, "STOP: .env must name the development database, not the race database.\n");
    exit(1);
}

$server = new PDO("mysql:host={$env['DB_HOST']};port={$env['DB_PORT']}", $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$secrets = $root.'/.env.concurrency.company';

if ($command === 'destroy') {
    $server->exec('DROP DATABASE IF EXISTS `'.RACE_DATABASE.'`');
    $server->exec("DROP USER IF EXISTS '".RACE_ACCOUNT."'@'localhost'");
    if (is_file($secrets)) {
        unlink($secrets);
    }
    echo 'destroyed '.RACE_DATABASE.' and '.RACE_ACCOUNT."\n";
    exit(0);
}

$exists = (int) $server->query("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '".RACE_DATABASE."'")->fetchColumn();
if ($exists > 0 || is_file($secrets)) {
    fwrite(STDERR, "STOP: the race database or its secrets file already exists. Run destroy first. Nothing was changed.\n");
    exit(1);
}

$password = bin2hex(random_bytes(16));
$server->exec('CREATE DATABASE `'.RACE_DATABASE.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$server->exec("DROP USER IF EXISTS '".RACE_ACCOUNT."'@'localhost'");
$server->exec("CREATE USER '".RACE_ACCOUNT."'@'localhost' IDENTIFIED BY '{$password}'");
$server->exec('GRANT ALL PRIVILEGES ON `'.RACE_DATABASE.'`.* TO \''.RACE_ACCOUNT.'\'@\'localhost\'');

$server->exec('USE `'.RACE_DATABASE.'`');
$server->exec('SET FOREIGN_KEY_CHECKS=0');
$tables = $server->query("SELECT table_name FROM information_schema.tables WHERE table_schema = '{$source}' AND table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    $server->exec($server->query("SHOW CREATE TABLE `{$source}`.`{$table}`")->fetch(PDO::FETCH_NUM)[1]);
}
$server->exec('INSERT INTO `'.RACE_DATABASE."`.migrations (id, migration, batch) SELECT id, migration, batch FROM `{$source}`.migrations");
$server->exec('SET FOREIGN_KEY_CHECKS=1');

$uuid = $server->query('SELECT @@server_uuid')->fetchColumn();
file_put_contents($secrets, 'COMPANY_RACE_DB_USERNAME='.RACE_ACCOUNT."\nCOMPANY_RACE_DB_PASSWORD={$password}\nCOMPANY_RACE_DB_SERVER_UUID={$uuid}\n");

echo 'created '.RACE_DATABASE.' ('.count($tables).' tables) and '.RACE_ACCOUNT."\n";
