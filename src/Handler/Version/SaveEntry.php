<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Version;

use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Data\VersionEntry;
use PDO;

/** Writes an entry of the version table and overwrites the one the file already has. */
final class SaveEntry
{
    private const ON_CONFLICT = ' ON CONFLICT (source, file_name) DO UPDATE SET checksum = excluded.checksum, '
        . 'done_statements = excluded.done_statements, done_checksum = excluded.done_checksum, '
        . 'running_statement = excluded.running_statement, finished_at = excluded.finished_at';

    public function __construct(private readonly PDO $pdo, private readonly Dialect $dialect)
    {
    }

    public function __invoke(VersionEntry $entry): void
    {
        $isMySql = $this->dialect === Dialect::MySql;
        $this->pdo->prepare(sprintf(
            '%s INTO %s (source, file_name, checksum, done_statements, done_checksum, running_statement, finished_at) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?)%s',
            $isMySql ? 'REPLACE' : 'INSERT',
            CreateVersionTable::TABLE,
            $isMySql ? '' : self::ON_CONFLICT,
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
