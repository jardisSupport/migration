<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Connection;

use Closure;
use JardisSupport\Migration\Exception\MigrationRefused;
use PDO;
use PDOException;

/** Switches a SQLite database to write-ahead logging, which it keeps from then on. */
final class EnableWal
{
    private const SQLITE_BUSY = 5;

    /**
     * @param Closure(Closure(): bool): bool $waitUntil needed because SQLite ignores its busy timeout for this switch
     */
    public function __construct(private readonly PDO $pdo, private readonly Closure $waitUntil)
    {
    }

    /**
     * @throws MigrationRefused
     */
    public function __invoke(): void
    {
        if (!($this->waitUntil)($this->switch(...))) {
            throw new MigrationRefused('The SQLite database stayed locked by another process. Start again later.');
        }
    }

    private function switch(): bool
    {
        try {
            $this->pdo->exec('PRAGMA journal_mode=WAL');
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === self::SQLITE_BUSY) {
                return false;
            }
            throw $exception;
        }

        return true;
    }
}
