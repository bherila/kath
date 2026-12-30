<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** Tests empty their database, so any other one must be refused. Nothing here connects. */
final class DatabaseSafetyTest extends TestCase
{
    private const array DISPOSABLE = [
        'driver' => 'mariadb', 'url' => null, 'host' => '127.0.0.1', 'port' => '33306', 'unix_socket' => '',
        'database' => 'kath_test', 'username' => 'kath_test', 'password' => 'kath_test', 'prefix' => '',
    ];

    private function check(array $settings): void
    {
        config(['database.connections.candidate' => $settings]);
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('candidate');
        try {
            $this->assertDatabaseIsSafe();
        } finally {
            DB::setDefaultConnection($default);
        }
    }

    public function test_the_disposable_mariadb_is_accepted(): void
    {
        $this->check(self::DISPOSABLE);
        $this->addToAssertionCount(1);
    }

    #[DataProvider('refused')]
    public function test_any_other_database_is_refused(array $change): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SAFETY ERROR');
        $this->check($change + self::DISPOSABLE);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function refused(): array
    {
        return [
            'another name' => [['database' => 'kath']],
            'another user' => [['username' => 'root']],
            'another server' => [['host' => 'db.example.test']],
            'the usual port' => [['port' => '3306']],
            'a socket, which overrides the address' => [['unix_socket' => '/var/run/mysqld/mysqld.sock']],
            'an address, which overrides everything' => [['url' => 'mariadb://kath_test:secret@db.example.test:33306/kath_test']],
            'a separate writer' => [['write' => ['host' => 'db.example.test']]],
            'another driver' => [['driver' => 'mysql']],
            'a SQLite file' => [['driver' => 'sqlite', 'database' => '/tmp/database.sqlite']],
        ];
    }
}
