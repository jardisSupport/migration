<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Connection;

use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Exception\MigrationRefused;
use PDO;

/** SQL dialect of a connection. */
final class ResolveDialect
{
    /**
     * @throws MigrationRefused
     */
    public function __invoke(PDO $pdo): Dialect
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        return Dialect::tryFrom($driver) ?? throw new MigrationRefused(sprintf(
            'No migrations for the PDO driver "%s", supported: %s.',
            $driver,
            implode(', ', array_column(Dialect::cases(), 'value')),
        ));
    }
}
