<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Check;

use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Data\VersionEntry;
use JardisSupport\Migration\Exception\MigrationRefused;

/** Files that have run and no longer exist. A file that has run only in part must exist. */
final class FindMissingFiles
{
    /**
     * @param list<MigrationFile> $migrations
     * @param array<string, VersionEntry> $entries
     * @return list<string> `source/file name`
     * @throws MigrationRefused
     */
    public function __invoke(array $migrations, array $entries): array
    {
        $missing = $entries;
        foreach ($migrations as $migration) {
            unset($missing[$migration->file->source . '/' . $migration->file->fileName]);
        }
        foreach ($missing as $key => $entry) {
            if ($entry->finishedAt === null) {
                throw new MigrationRefused(sprintf(
                    '%s: ran only up to statement %d and no longer exists. Restore the file.',
                    $key,
                    $entry->doneStatements,
                ));
            }
        }

        return array_keys($missing);
    }
}
