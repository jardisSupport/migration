<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Check;

use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Data\VersionEntry;
use JardisSupport\Migration\Exception\MigrationRefused;

/**
 * Refuses a new file that has run under another number or another name and whose earlier file is gone: it would run a
 * second time. While the earlier file exists, the new one is a migration of its own that shares the name or content.
 */
final class CheckRenumbering
{
    /**
     * @param list<MigrationFile> $migrations
     * @param array<string, VersionEntry> $entries
     * @throws MigrationRefused
     */
    public function __invoke(array $migrations, array $entries): void
    {
        $present = [];
        foreach ($migrations as $migration) {
            $present[$migration->file->source . '/' . $migration->file->fileName] = true;
        }
        $recorded = [];
        foreach (array_diff_key($entries, $present) as $entry) {
            $recorded[$entry->source . '/' . substr($entry->fileName, 5)] = $entry->fileName;
            $recorded[$entry->source . '/' . $entry->checksum] = $entry->fileName;
        }

        foreach ($migrations as $migration) {
            $file = $migration->file;
            if ($file->name === null || isset($entries[$file->source . '/' . $file->fileName])) {
                continue;
            }
            $earlier = $recorded[$file->source . '/' . $file->name . '.sql']
                ?? $recorded[$file->source . '/' . $migration->checksum]
                ?? null;
            if ($earlier !== null) {
                throw new MigrationRefused(sprintf(
                    '%s: the same migration ran in this database as %s. Restore that file name, or give a new '
                    . 'migration a name and content of its own. In development, "make db-reset" rebuilds the '
                    . 'database and deletes its data.',
                    $file->label,
                    $earlier,
                ));
            }
        }
    }
}
