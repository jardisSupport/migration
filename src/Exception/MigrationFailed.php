<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Exception;

use PDOException;
use RuntimeException;

/** The database reported an error while a migration file ran; the message names the file and the state left behind. */
final class MigrationFailed extends RuntimeException
{
    public function __construct(public readonly string $path, string $problem, PDOException $previous)
    {
        parent::__construct(sprintf('%s: %s', $path, $problem), 0, $previous);
    }
}
