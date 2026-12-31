<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Version;

use Closure;
use JardisSupport\Migration\Data\PlannedMigration;
use JardisSupport\Migration\Data\VersionEntry;

/** Entry for a planned file: completely done, or stopped at the given progress. */
final class BuildEntry
{
    /**
     * @param Closure(list<string>, int): string $hashStatements
     */
    public function __construct(private readonly Closure $hashStatements)
    {
    }

    /**
     * @param int|null $doneStatements null when the file is finished
     */
    public function __invoke(
        PlannedMigration $planned,
        ?int $doneStatements = null,
        ?int $runningStatement = null,
    ): VersionEntry {
        $done = $doneStatements ?? count($planned->statements);

        return new VersionEntry(
            $planned->migration->file->source,
            $planned->migration->file->fileName,
            $planned->migration->checksum,
            $done,
            ($this->hashStatements)($planned->statements, $done),
            $runningStatement,
            $doneStatements === null ? gmdate('Y-m-d H:i:s') : null,
        );
    }
}
