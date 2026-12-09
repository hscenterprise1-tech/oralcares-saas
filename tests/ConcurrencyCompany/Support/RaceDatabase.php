<?php

namespace Tests\ConcurrencyCompany\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The hard guard in front of everything the Company race tests do to a database: migrating,
 * truncating, seeding, racing.
 *
 * A connection passes only when the live server says, for that very connection, that it is MySQL,
 * the selected database is exactly `oralcares_company_finance_race`, the signed-in account is
 * exactly `oralcares_cfr@localhost`, and the server is the expected one (its `@@server_uuid`, from
 * `.env.concurrency.company`, and port). Nothing is matched by substring and anything it cannot
 * verify fails closed.
 */
final class RaceDatabase
{
    public const DATABASE = 'oralcares_company_finance_race';

    public const ACCOUNT = 'oralcares_cfr@localhost';

    public const PORT = 3307;

    /**
     * @throws UnsafeRaceConnection
     */
    public static function assertIsolated(?Connection $connection = null): void
    {
        $connection ??= DB::connection();

        if ($connection->getDriverName() !== 'mysql') {
            throw new UnsafeRaceConnection("Refusing a {$connection->getDriverName()} connection: the race tests run on MySQL only.");
        }

        $expectedServer = (string) getenv('COMPANY_RACE_DB_SERVER_UUID');
        if ($expectedServer === '') {
            throw new UnsafeRaceConnection('Refusing: the expected server identity (COMPANY_RACE_DB_SERVER_UUID) is not set.');
        }

        try {
            $live = $connection->selectOne('SELECT DATABASE() AS db, CURRENT_USER() AS account, @@server_uuid AS server, @@port AS port');
        } catch (Throwable $e) {
            throw new UnsafeRaceConnection('Refusing: the connection could not be verified.', 0, $e);
        }

        $mismatch = match (true) {
            $live === null => 'no answer',
            $live->db !== self::DATABASE => 'database is '.var_export($live->db, true),
            $live->account !== self::ACCOUNT => 'account is '.var_export($live->account, true),
            $live->server !== $expectedServer => 'unexpected server',
            (int) $live->port !== self::PORT => 'unexpected port '.$live->port,
            default => null,
        };

        if ($mismatch !== null) {
            throw new UnsafeRaceConnection("Refusing: {$mismatch}; expected exactly ".self::DATABASE.' as '.self::ACCOUNT.'.');
        }
    }

    /**
     * Empty every table except `migrations`, after the guard. Table names are qualified with the
     * isolated database, so a statement can reach no other.
     *
     * @throws UnsafeRaceConnection
     */
    public static function truncateAll(?Connection $connection = null): void
    {
        $connection ??= DB::connection();
        self::assertIsolated($connection);

        $tables = $connection->select(
            "SELECT table_name AS name FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE' AND table_name <> 'migrations'",
            [self::DATABASE],
        );

        $connection->statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($tables as $table) {
                $connection->statement('TRUNCATE TABLE `'.self::DATABASE.'`.`'.str_replace('`', '', $table->name).'`');
            }
        } finally {
            $connection->statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }
}
