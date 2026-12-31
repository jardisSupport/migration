<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Tests\Support;

use JardisSupport\Migration\Data\Dialect;
use PDO;

/** One of the four real databases of the tests. A database that cannot be reached fails the test. */
final class TestDatabase
{
    public const NAMES = ['mysql', 'mariadb', 'postgres', 'sqlite'];

    public readonly Dialect $dialect;

    /**
     * @param string $sqliteFile used by SQLite only
     */
    public function __construct(public readonly string $name, private readonly string $sqliteFile)
    {
        $this->dialect = match ($name) {
            'mysql', 'mariadb' => Dialect::MySql,
            'postgres' => Dialect::Postgres,
            'sqlite' => Dialect::Sqlite,
        };
    }

    public function connect(): PDO
    {
        if ($this->dialect === Dialect::Sqlite) {
            return new PDO('sqlite:' . $this->sqliteFile);
        }
        $env = fn (string $key): string => (string) getenv(strtoupper($this->name) . '_' . $key);

        return new PDO(
            sprintf('%s:host=%s;port=%s;dbname=%s', $this->dialect->value, $env('HOST'), $env('PORT'), $env('DATABASE')),
            $env('USER'),
            $env('PASSWORD'),
        );
    }

    /** Drops everything in the server databases, which all tests share. */
    public function clear(PDO $pdo): void
    {
        if ($this->dialect === Dialect::Postgres) {
            $pdo->exec('SET client_min_messages = warning; DROP SCHEMA public CASCADE; CREATE SCHEMA public');
        }
        if ($this->dialect === Dialect::MySql) {
            foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
                $pdo->exec('DROP TABLE `' . $table . '`');
            }
        }
    }

    /** A CREATE TABLE statement that keeps the database busy for about the given time. */
    public function slowTable(string $table, int $seconds): string
    {
        return sprintf('CREATE TABLE %s AS ', $table) . match ($this->dialect) {
            Dialect::MySql => sprintf('SELECT SLEEP(%d) AS x', $seconds),
            Dialect::Postgres => sprintf('SELECT 1 AS x FROM pg_sleep(%d)', $seconds),
            Dialect::Sqlite => sprintf(
                'WITH RECURSIVE c(x) AS (SELECT 1 UNION ALL SELECT x + 1 FROM c WHERE x < %d) SELECT max(x) AS x FROM c',
                $seconds * 5_000_000,
            ),
        };
    }
}
