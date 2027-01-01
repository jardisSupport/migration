<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Data;

/** A migration file that passed all checks and still has to run or to be recorded. */
final readonly class PlannedMigration
{
    /**
     * @param list<string> $statements all statements of the file
     * @param int $doneStatements number of statements an earlier run has completed
     * @param bool $adopted true when the database already has all tables: the file is recorded and not run
     * @param VersionEntry|null $previous entry of a finished draft that runs again because tables were added
     */
    public function __construct(
        public MigrationFile $migration,
        public array $statements,
        public int $doneStatements,
        public bool $adopted,
        public ?VersionEntry $previous = null,
    ) {
    }
}
