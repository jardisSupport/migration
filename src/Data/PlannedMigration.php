<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Data;

/** A migration file that passed all checks and still has to run or to be recorded. */
final readonly class PlannedMigration
{
    /**
     * @param list<string> $statements all statements of the file
     * @param array<int, string> $pending the statements that still have to run, by position in the file
     * @param bool $adopted true when the database already has all tables: the file is recorded and not run
     * @param VersionEntry|null $previous entry to replace: the file is a finished draft that gained tables
     */
    public function __construct(
        public MigrationFile $migration,
        public array $statements,
        public array $pending,
        public bool $adopted,
        public ?VersionEntry $previous = null,
    ) {
    }
}
