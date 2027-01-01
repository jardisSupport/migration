<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Run;

use Closure;
use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Data\PlannedMigration;
use JardisSupport\Migration\Data\VersionEntry;
use JardisSupport\Migration\Exception\MigrationRefused;

/** Checks every file against the database and returns those that have to run, in run order. */
final class PlanMigrations
{
    /**
     * @param Closure(MigrationFile): list<string> $splitStatements
     * @param Closure(MigrationFile, list<string>, VersionEntry, array<string, list<string>>): bool $addsOnlyTables
     * @param Closure(MigrationFile, list<string>, VersionEntry): void $checkEntry
     * @param Closure(MigrationFile, list<string>): void $refuseForbiddenStatements
     * @param Closure(MigrationFile, list<string>, array<string, list<string>>): bool $decideAdoption
     */
    public function __construct(
        private readonly Closure $splitStatements,
        private readonly Closure $addsOnlyTables,
        private readonly Closure $checkEntry,
        private readonly Closure $refuseForbiddenStatements,
        private readonly Closure $decideAdoption,
    ) {
    }

    /**
     * @param list<MigrationFile> $migrations
     * @param array<string, VersionEntry> $entries
     * @param array<string, list<string>> $columns
     * @return list<PlannedMigration>
     * @throws MigrationRefused
     */
    public function __invoke(array $migrations, array $entries, array $columns): array
    {
        $planned = [];
        foreach ($migrations as $migration) {
            $entry = $entries[$migration->file->source . '/' . $migration->file->fileName] ?? null;
            $statements = ($this->splitStatements)($migration);
            $previous = null;
            if ($entry !== null && ($this->addsOnlyTables)($migration, $statements, $entry, $columns)) {
                $previous = $entry;
            } elseif ($entry !== null) {
                ($this->checkEntry)($migration, $statements, $entry);
                if ($entry->finishedAt !== null) {
                    continue;
                }
            }

            ($this->refuseForbiddenStatements)($migration, $statements);
            $adopted = $entry === null
                && $migration->header?->state !== null
                && ($this->decideAdoption)($migration, $statements, $columns);
            $done = $previous === null ? $entry->doneStatements ?? 0 : 0;
            $planned[] = new PlannedMigration($migration, $statements, $done, $adopted, $previous);
        }

        return $planned;
    }
}
