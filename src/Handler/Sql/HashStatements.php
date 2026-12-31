<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Sql;

/** Checksum of the first statements of a file; comments and the statements behind them do not count. */
final class HashStatements
{
    /**
     * @param list<string> $statements
     */
    public function __invoke(array $statements, int $count): string
    {
        return hash('sha256', implode(";\n", array_slice($statements, 0, $count)));
    }
}
