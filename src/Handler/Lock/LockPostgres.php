<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Lock;

use Closure;
use JardisSupport\Migration\Data\MigrationResult;
use JardisSupport\Migration\Exception\MigrationRefused;
use PDO;
use PDOException;

/** Runs under a PostgreSQL session lock, which is valid within the current database. */
final class LockPostgres
{
    private const KEY = "hashtext('jardis_migration')";

    /**
     * @param Closure(Closure(): bool): bool $waitUntil
     */
    public function __construct(private readonly PDO $pdo, private readonly Closure $waitUntil)
    {
    }

    /**
     * @param Closure(): MigrationResult $run
     * @throws MigrationRefused when another process keeps the lock
     */
    public function __invoke(Closure $run): MigrationResult
    {
        if (!($this->waitUntil)(fn (): bool => $this->call('pg_try_advisory_lock'))) {
            throw new MigrationRefused(
                'Another migration is still running in this database. Start again when it is done.',
            );
        }

        try {
            return $run();
        } finally {
            $this->release();
        }
    }

    /** A lost connection has released the lock already; its error must not cover the one of the run. */
    private function release(): void
    {
        try {
            $this->call('pg_advisory_unlock');
        } catch (PDOException) {
        }
    }

    private function call(string $function): bool
    {
        $statement = $this->pdo->query(sprintf('SELECT CASE WHEN %s(%s) THEN 1 ELSE 0 END', $function, self::KEY));

        return $statement !== false && (int) $statement->fetchColumn() === 1;
    }
}
