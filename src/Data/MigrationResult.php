<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Data;

/** Outcome of a run. Every list holds file paths relative to the project, in run order. */
final readonly class MigrationResult
{
    /**
     * @param list<string> $applied files that ran now
     * @param list<string> $skipped files that had run before, or that another process ran in the meantime
     * @param list<string> $adopted files recorded without running because the database already has their tables
     */
    public function __construct(
        public array $applied,
        public array $skipped,
        public array $adopted,
    ) {
    }
}
