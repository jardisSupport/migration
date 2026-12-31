<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Version;

use JardisSupport\Migration\Data\Dialect;
use PDO;

/** Creates the version table when the database has none yet. */
final class CreateVersionTable
{
    public const TABLE = 'jardis_migration';

    public function __construct(private readonly PDO $pdo, private readonly Dialect $dialect)
    {
    }

    public function __invoke(): void
    {
        $isMySql = $this->dialect === Dialect::MySql;
        $this->pdo->exec(sprintf(
            'CREATE TABLE IF NOT EXISTS %s ('
            . 'source VARCHAR(255) NOT NULL, '
            . 'file_name VARCHAR(255) NOT NULL, '
            . 'checksum CHAR(64) NOT NULL, '
            . 'done_statements INTEGER NOT NULL, '
            . 'done_checksum CHAR(64) NOT NULL, '
            . 'running_statement INTEGER NULL, '
            . 'finished_at %s NULL, '
            . 'PRIMARY KEY (source, file_name))%s',
            self::TABLE,
            $isMySql ? 'DATETIME' : 'TIMESTAMP',
            $isMySql ? ' ENGINE=InnoDB DEFAULT CHARACTER SET ascii COLLATE ascii_bin' : '',
        ));
    }
}
