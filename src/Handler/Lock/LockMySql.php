<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Lock;

use Closure;
use JardisSupport\Migration\Data\MigrationResult;
use JardisSupport\Migration\Exception\MigrationRefused;
use PDO;
use PDOException;

/** Runs under a MySQL/MariaDB session lock. Its name carries the database because such locks are server-wide. */
final class LockMySql
{
    public function __construct(private readonly PDO $pdo, private readonly int $waitSeconds)
    {
    }

    /**
     * @param Closure(): MigrationResult $run
     * @throws MigrationRefused when another process keeps the lock
     */
    public function __invoke(Closure $run): MigrationResult
    {
        if ($this->call('GET_LOCK(%s, ' . $this->waitSeconds . ')') !== 1) {
            throw new MigrationRefused(sprintf(
                'Another migration is still running in this database after %d seconds. Start again when it is done.',
                $this->waitSeconds,
            ));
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
            $this->call('RELEASE_LOCK(%s)');
        } catch (PDOException) {
        }
    }

    private function call(string $function): int
    {
        $name = "CONCAT('jardis_migration_', MD5(DATABASE()))";
        $statement = $this->pdo->query('SELECT ' . sprintf($function, $name));

        return $statement === false ? 0 : (int) ($statement->fetchAll(PDO::FETCH_COLUMN)[0] ?? 0);
    }
}
