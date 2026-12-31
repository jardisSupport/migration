<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Check;

use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Exception\MigrationRefused;

/**
 * Statements that would end the transaction of the file, leave the database the version table belongs to, or switch
 * off the automatic commit the version table relies on.
 */
final class RefuseForbiddenStatements
{
    private const FORBIDDEN = '/^(?:(?:USE|PRAGMA|'
        . 'BEGIN|START\s+TRANSACTION|COMMIT|END|ROLLBACK|ABORT|SAVEPOINT|RELEASE)\b|'
        . 'SET\b(?:.*,)?\s*(?:@@)?'
        . '(?:(?:SESSION|LOCAL|GLOBAL|PERSIST|PERSIST_ONLY)[\s.]+)?'
        . '`?autocommit`?\s*:?=)/is';

    /**
     * @param list<string> $statements
     * @throws MigrationRefused
     */
    public function __invoke(MigrationFile $migration, array $statements): void
    {
        foreach ($statements as $index => $statement) {
            if (preg_match(self::FORBIDDEN, $statement) === 1) {
                throw new MigrationRefused(sprintf(
                    '%s: statement %d is not allowed in a migration: %s. Remove it, the run handles transactions.',
                    $migration->file->label,
                    $index + 1,
                    $statement,
                ));
            }
        }
    }
}
