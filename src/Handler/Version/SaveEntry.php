<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Version;

use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Data\VersionEntry;
use PDO;

/** Writes an entry of the version table. Only MySQL and MariaDB overwrite one, to keep the progress of a file. */
final class SaveEntry
{
    public function __construct(private readonly PDO $pdo, private readonly Dialect $dialect)
    {
    }

    /**
     * @param bool $replaces true when the file already has an entry that has to go first (PostgreSQL, SQLite)
     */
    public function __invoke(VersionEntry $entry, bool $replaces = false): void
    {
        if ($replaces) {
            $this->pdo->prepare('DELETE FROM ' . CreateVersionTable::TABLE . ' WHERE source = ? AND file_name = ?')
                ->execute([$entry->source, $entry->fileName]);
        }
        $this->pdo->prepare(sprintf(
            '%s INTO %s (source, file_name, checksum, done_statements, done_checksum, running_statement, finished_at) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?)',
            $this->dialect === Dialect::MySql ? 'REPLACE' : 'INSERT',
            CreateVersionTable::TABLE,
        ))->execute([
            $entry->source,
            $entry->fileName,
            $entry->checksum,
            $entry->doneStatements,
            $entry->doneChecksum,
            $entry->runningStatement,
            $entry->finishedAt,
        ]);
    }
}
