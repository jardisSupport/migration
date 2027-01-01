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
     * @param Closure(
     *     MigrationFile, list<string>, VersionEntry, array<string, list<string>>
     * ): (array<int, string>|null) $findAddedStatements
     * @param Closure(MigrationFile, list<string>, VersionEntry): void $checkEntry
     * @param Closure(MigrationFile, list<string>): void $refuseForbiddenStatements
     * @param Closure(MigrationFile, list<string>, array<string, list<string>>): bool $decideAdoption
     */
    public function __construct(
        private readonly Closure $splitStatements,
        private readonly Closure $findAddedStatements,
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
            $added = $entry === null
                ? null
                : ($this->findAddedStatements)($migration, $statements, $entry, $columns);
            if ($entry !== null && $added === null) {
                ($this->checkEntry)($migration, $statements, $entry);
            }
            if ($entry?->finishedAt !== null && $added === null) {
                continue;
            }

            ($this->refuseForbiddenStatements)($migration, $statements);
            $adopted = $entry === null
                && $migration->header?->state !== null
                && ($this->decideAdoption)($migration, $statements, $columns);
            $done = $entry->doneStatements ?? 0;
            $planned[] = new PlannedMigration(
                $migration,
                $statements,
                $adopted ? [] : $added ?? array_slice($statements, $done, null, true),
                $adopted,
                $added === null ? null : $entry,
            );
        }

        return $planned;
    }
}
