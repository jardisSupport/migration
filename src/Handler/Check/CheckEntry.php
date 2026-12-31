<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Check;

use Closure;
use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Data\VersionEntry;
use JardisSupport\Migration\Exception\MigrationRefused;
use JardisSupport\Migration\Handler\Version\CreateVersionTable;

/** Compares a file with its entry: what has run must be unchanged, and the outcome of every statement known. */
final class CheckEntry
{
    /**
     * @param Closure(list<string>, int): string $hashStatements
     */
    public function __construct(private readonly Closure $hashStatements)
    {
    }

    /**
     * @param list<string> $statements
     * @throws MigrationRefused
     */
    public function __invoke(MigrationFile $migration, array $statements, VersionEntry $entry): void
    {
        $isStopped = $entry->finishedAt === null && $entry->runningStatement === null;
        $isUnchanged = $isStopped
            ? ($this->hashStatements)($statements, $entry->doneStatements) === $entry->doneChecksum
            : $migration->checksum === $entry->checksum;
        if (!$isUnchanged) {
            throw new MigrationRefused(sprintf(
                '%s: %s in this database and was changed afterwards. Restore the file and put the change into a new '
                . 'migration. In development, "make db-reset" rebuilds the database and deletes its data.',
                $migration->file->label,
                $entry->finishedAt !== null ? 'ran' : sprintf('ran up to statement %d', $entry->doneStatements),
            ));
        }
        if ($entry->runningStatement !== null) {
            throw new MigrationRefused($this->unclear($migration, $statements, $entry, $entry->runningStatement));
        }
    }

    /**
     * @param list<string> $statements
     */
    private function unclear(MigrationFile $migration, array $statements, VersionEntry $entry, int $number): string
    {
        $where = sprintf(" WHERE source = '%s' AND file_name = '%s';", $entry->source, $entry->fileName);
        $update = 'UPDATE ' . CreateVersionTable::TABLE . ' SET running_statement = NULL';

        return sprintf(
            "%s: an earlier run was interrupted inside statement %d, its outcome is unknown:\n%s\n"
            . "Check that the statement no longer runs and whether its change is in the database. Then tell the "
            . "version table and start again.\nChange is there, go on behind it:\n%s\nChange is not there, run it "
            . "again:\n%s",
            $migration->file->label,
            $number,
            $statements[$number - 1] ?? '',
            sprintf(
                "%s, done_statements = %d, done_checksum = '%s'%s",
                $update,
                $number,
                ($this->hashStatements)($statements, $number),
                $where,
            ),
            // A row without any progress counts as not started, so this also works for the first statement.
            $update . $where,
        );
    }
}
