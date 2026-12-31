<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Data;

/**
 * One row of the version table: how far a migration file has run in this database.
 *
 * `runningStatement` is set while a statement runs in MySQL and MariaDB. Found set by a later run, it says that the
 * process ended inside this statement and that nobody knows its outcome.
 */
final readonly class VersionEntry
{
    /**
     * @param string $checksum checksum of the file body
     * @param int $doneStatements number of statements that ran, counted from the first
     * @param string $doneChecksum checksum of exactly these statements
     * @param int|null $runningStatement number of the running statement, counted from 1
     * @param string|null $finishedAt UTC time, null while the file has not run completely
     */
    public function __construct(
        public string $source,
        public string $fileName,
        public string $checksum,
        public int $doneStatements,
        public string $doneChecksum,
        public ?int $runningStatement,
        public ?string $finishedAt,
    ) {
    }
}
