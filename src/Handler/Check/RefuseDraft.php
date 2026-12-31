<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Check;

use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Data\SchemaState;
use JardisSupport\Migration\Exception\MigrationRefused;

/** A draft schema still changes with the model and must not reach production. */
final class RefuseDraft
{
    /**
     * @param list<MigrationFile> $migrations
     * @throws MigrationRefused
     */
    public function __invoke(array $migrations): void
    {
        foreach ($migrations as $migration) {
            if ($migration->header?->state === SchemaState::Draft) {
                throw new MigrationRefused(sprintf(
                    '%s: the schema is still a draft and does not run in production. Fix the schema first.',
                    $migration->file->label,
                ));
            }
        }
    }
}
