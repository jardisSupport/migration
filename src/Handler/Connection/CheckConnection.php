<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Connection;

use JardisSupport\Migration\Exception\MigrationRefused;
use PDO;

/** Refuses a connection that would hide SQL errors or whose open transaction could undo the version table. */
final class CheckConnection
{
    public function __construct(private readonly PDO $pdo)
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
    }
}
