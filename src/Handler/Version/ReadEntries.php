<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Version;

use JardisSupport\Migration\Data\VersionEntry;
use PDO;

/** Entries of the version table. A file whose first statement failed has changed nothing and does not count. */
final class ReadEntries
{
    private const SQL = 'SELECT source, file_name, checksum, done_statements, done_checksum, running_statement, '
        . 'finished_at FROM ' . CreateVersionTable::TABLE
        . ' WHERE done_statements > 0 OR running_statement IS NOT NULL OR finished_at IS NOT NULL'
        . ' ORDER BY source, file_name';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, VersionEntry> by `source/file name`
     */
    public function __invoke(): array
    {
        $statement = $this->pdo->query(self::SQL);

        $entries = [];
        foreach ($statement === false ? [] : $statement->fetchAll(PDO::FETCH_NUM) as $row) {
            $entries[$row[0] . '/' . $row[1]] = new VersionEntry(
                (string) $row[0],
                (string) $row[1],
                (string) $row[2],
                (int) $row[3],
                (string) $row[4],
                $row[5] === null ? null : (int) $row[5],
                $row[6] === null ? null : (string) $row[6],
            );
        }

        return $entries;
    }
}
