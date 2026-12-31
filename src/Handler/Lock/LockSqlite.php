<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Lock;

use Closure;
use JardisSupport\Migration\Data\MigrationResult;
use PDO;

/**
 * Bounds how long SQLite waits for another process. The lock itself is the transaction of each file, which reads the
 * version table again.
 */
final class LockSqlite
{
    public function __construct(private readonly PDO $pdo, private readonly int $waitSeconds)
    {
    }

    /**
     * @param Closure(): MigrationResult $run
     */
    public function __invoke(Closure $run): MigrationResult
    {
        $statement = $this->pdo->query('PRAGMA busy_timeout');
        $before = $statement === false ? 0 : (int) $statement->fetchColumn();
        $statement = null;
        $this->pdo->exec('PRAGMA busy_timeout=' . $this->waitSeconds * 1000);

        try {
            return $run();
        } finally {
            $this->pdo->exec('PRAGMA busy_timeout=' . $before);
        }
    }
}
