<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Run;

use Closure;
use JardisSupport\Migration\Data\PlannedMigration;
use JardisSupport\Migration\Data\VersionEntry;
use JardisSupport\Migration\Exception\MigrationFailed;
use PDO;
use PDOException;

/**
 * Runs a file statement by statement (MySQL, MariaDB), where every schema change commits at once.
 *
 * Before statement n the version table says "n - 1 done, n running". A reported error clears "running", so the next
 * run repeats n; a draft that gained tables starts over instead. A process that dies leaves it set, and the next run
 * stops there.
 */
final class RunStepwise
{
    /**
     * @param Closure(PlannedMigration, ?int, ?int): VersionEntry $buildEntry
     * @param Closure(VersionEntry): void $saveEntry
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly Closure $buildEntry,
        private readonly Closure $saveEntry,
    ) {
    }

    /**
     * @return bool always true, the session lock keeps other processes out
     * @throws MigrationFailed
     */
    public function __invoke(PlannedMigration $planned): bool
    {
        $pending = $planned->adopted ? [] : array_slice($planned->statements, $planned->doneStatements);
        foreach ($pending as $index => $statement) {
            $this->runStatement($planned, $planned->doneStatements + $index + 1, $statement);
        }
        ($this->saveEntry)(($this->buildEntry)($planned, null, null));

        return true;
    }

    private function runStatement(PlannedMigration $planned, int $number, string $statement): void
    {
        ($this->saveEntry)(($this->buildEntry)($planned, $number - 1, $number));
        try {
            $this->execute($statement);
        } catch (PDOException $exception) {
            $next = match (true) {
                !$this->recordFailure($planned, $number - 1) =>
                    'The outcome is unknown because the connection was lost. The next start says how to go on.',
                $planned->previous !== null =>
                    'Correct the file and start again. If this run has already created an added table, the next one '
                    . 'refuses the file: in development, "make db-reset" rebuilds the database and deletes its data.',
                default =>
                    sprintf('Correct the file from statement %d on and start again, it continues there.', $number),
            };
            throw new MigrationFailed($planned->migration->file->label, sprintf(
                "statement %d failed: %s\n%s\n%s",
                $number,
                $exception->getMessage(),
                $statement,
                $next,
            ), $exception);
        }
    }

    /**
     * Reads every result to its end: an open one would block the version table, and a procedure can report its error
     * behind the first result.
     */
    private function execute(string $sql): void
    {
        $result = $this->pdo->query($sql);
        if ($result === false) {
            return;
        }
        do {
            while ($result->columnCount() > 0 && $result->fetch(PDO::FETCH_NUM) !== false) {
                continue;
            }
        } while ($result->nextRowset());
        $result->closeCursor();
    }

    /**
     * Clears "running". For a draft that gained tables the previous entry comes back instead of the progress: only it
     * proves that the existing tables are unchanged, and the next run checks that again.
     */
    private function recordFailure(PlannedMigration $planned, int $done): bool
    {
        try {
            ($this->saveEntry)($planned->previous ?? ($this->buildEntry)($planned, $done, null));
        } catch (PDOException) {
            return false;
        }

        return true;
    }
}
