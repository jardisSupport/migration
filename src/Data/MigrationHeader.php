<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Data;

/** Header of a migration file. State and tables are set only in the initial schema of the application. */
final readonly class MigrationHeader
{
    /**
     * @param array<string, list<string>> $tables column names by table name, in schema order
     */
    public function __construct(
        public int $formatVersion,
        public ?SchemaState $state = null,
        public array $tables = [],
    ) {
    }
}
