<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Run;

use Closure;
use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Data\PlannedMigration;
use JardisSupport\Migration\Data\VersionEntry;
use JardisSupport\Migration\Exception\MigrationFailed;
use PDO;
use PDOException;
use Throwable;

/**
 * Runs a file and records it in one transaction (PostgreSQL, SQLite): all of it or nothing.
 *
 * Reads the version table again inside the transaction, because in SQLite this transaction is the only lock.
 */
final class RunInTransaction
{
    /**
     * @param Closure(): array<string, VersionEntry> $readEntries
     * @param Closure(PlannedMigration): VersionEntry $buildEntry
     * @param Closure(VersionEntry, bool): void $saveEntry
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly Dialect $dialect,
        private readonly Closure $readEntries,
        private readonly Closure $buildEntry,
        private readonly Closure $saveEntry,
    ) {
    }

    /**
     * @return bool false when another process has recorded the file in the meantime
     * @throws MigrationFailed
     */
    public function __invoke(PlannedMigration $planned): bool
    {
        $file = $planned->migration->file;
        try {
            $this->pdo->exec($this->dialect === Dialect::Sqlite ? 'BEGIN IMMEDIATE' : 'BEGIN');
        } catch (PDOException $exception) {
            throw new MigrationFailed($file->label, 'could not start: ' . $exception->getMessage(), $exception);
        }

        try {
            $entry = ($this->readEntries)()[$file->source . '/' . $file->fileName] ?? null;
            if ($entry?->checksum !== $planned->previous?->checksum) {
                $this->rollBack();

                return false;
            }
            $this->runStatements($planned);
            ($this->saveEntry)(($this->buildEntry)($planned), $planned->previous !== null);
            $this->commit($file->label);
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }

        return true;
    }

    private function runStatements(PlannedMigration $planned): void
    {
        foreach ($planned->pending as $index => $statement) {
            try {
                $this->pdo->exec($statement);
            } catch (PDOException $exception) {
                throw new MigrationFailed($planned->migration->file->label, sprintf(
                    "statement %d failed, the file changed nothing: %s\n%s\nCorrect the file and start again.",
                    $index + 1,
                    $exception->getMessage(),
                    $statement,
                ), $exception);
            }
        }
    }

    private function commit(string $label): void
    {
        try {
            $this->pdo->exec('COMMIT');
        } catch (PDOException $exception) {
            throw new MigrationFailed($label, 'commit failed: ' . $exception->getMessage(), $exception);
        }
    }

    /** SQLite and a lost connection have rolled back already; their error must not cover the first one. */
    private function rollBack(): void
    {
        try {
            $this->pdo->exec('ROLLBACK');
        } catch (PDOException) {
        }
    }
}
