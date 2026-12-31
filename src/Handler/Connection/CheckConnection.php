<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Connection;

use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Exception\MigrationRefused;
use PDO;

/** Refuses a connection that would hide SQL errors or lose the version table with an open transaction. */
final class CheckConnection
{
    public function __construct(private readonly PDO $pdo, private readonly Dialect $dialect)
    {
    }

    /**
     * @throws MigrationRefused
     */
    public function __invoke(): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new MigrationRefused('The connection hides SQL errors. Set PDO::ATTR_ERRMODE to ERRMODE_EXCEPTION.');
        }
        if ($this->pdo->inTransaction()) {
            throw new MigrationRefused('The connection has an open transaction. Migrate before you start one.');
        }
        if ($this->dialect === Dialect::MySql && !$this->commitsAutomatically()) {
            throw new MigrationRefused(
                'The connection has autocommit switched off, the migration would be lost. '
                . 'Run "SET autocommit = 1" first.',
            );
        }
    }

    private function commitsAutomatically(): bool
    {
        $statement = $this->pdo->query('SELECT @@autocommit');

        return $statement !== false && (int) $statement->fetchAll(PDO::FETCH_COLUMN)[0] === 1;
    }
}
