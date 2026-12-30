<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Stops every test unless it uses a disposable database, whatever .env says.
 *
 * phpunit.xml uses SQLite in memory. phpunit.mariadb.xml runs the same tests on a
 * MariaDB made for them: only that name, user, address and port are accepted, so a
 * real database is refused even when it is on this machine.
 */
abstract class SafeTestCase extends BaseTestCase
{
    /** The only MariaDB tests may use. RefreshDatabase empties it. */
    private const array DISPOSABLE = [
        'driver' => 'mariadb',
        'host' => '127.0.0.1',
        'port' => '33306',
        'database' => 'kath_test',
        'username' => 'kath_test',
        'unix_socket' => '',
    ];

    /**
     * Verify the database before any trait can migrate or empty it.
     */
    protected function setUpTraits(): array
    {
        $this->assertDatabaseIsSafe();

        return parent::setUpTraits();
    }

    /**
     * @throws RuntimeException if the active connection is not a disposable test database
     */
    protected function assertDatabaseIsSafe(): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() === 'sqlite' && $connection->getDatabaseName() === ':memory:') {
            return;
        }

        // The resolved settings, after any DB_URL has been applied.
        $settings = $connection->getConfig();
        $safe = ! isset($settings['read']) && ! isset($settings['write']);
        foreach (self::DISPOSABLE as $key => $value) {
            $safe = $safe && (string) ($settings[$key] ?? '') === $value;
        }

        if (! $safe) {
            throw new RuntimeException(
                "SAFETY ERROR: Tests refuse the '{$connection->getDriverName()}' database '{$connection->getDatabaseName()}', ".
                "because they empty the database they use.\n\n".
                'Run composer test for SQLite in memory, or composer test:mariadb for the disposable MariaDB in README.md.'
            );
        }
    }

    /**
     * Get the current database driver name for assertions in tests.
     */
    protected function getDatabaseDriver(): string
    {
        return DB::connection()->getDriverName();
    }

    /**
     * Get the current database name for assertions in tests.
     */
    protected function getDatabaseName(): string
    {
        return DB::connection()->getDatabaseName();
    }
}
