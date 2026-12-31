<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Exception;

use RuntimeException;

/** A migration file or its directory breaks the format; the message names the path and the way out. */
final class InvalidMigrationFile extends RuntimeException
{
    public function __construct(public readonly string $path, string $problem)
    {
        parent::__construct(sprintf('%s: %s', $path, $problem));
    }
}
