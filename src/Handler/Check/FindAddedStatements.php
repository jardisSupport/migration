<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Check;

use Closure;
use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Data\SchemaState;
use JardisSupport\Migration\Data\VersionEntry;

/**
 * Finds the statements of the tables that a draft gained after it has run completely. Without them, exactly the
 * statements that ran must remain.
 */
final class FindAddedStatements
{
    private const CREATE_TABLE = '/^CREATE\s+TABLE\b/i';
    private const ALLOWED = '/^(?:CREATE\s+(?:TABLE|(?:UNIQUE\s+)?INDEX)\s+IF\s+NOT\s+EXISTS|COMMENT\s+ON)\b/i';

    /**
     * @param Closure(list<string>, int): string $hashStatements
     */
    public function __construct(private readonly Closure $hashStatements)
    {
    }

    /**
     * Each CREATE TABLE starts the next table of the header; the statements behind it belong to that table.
     *
     * @param list<string> $statements
     * @param array<string, list<string>> $columns existing columns by table, in lower case
     * @return array<int, string>|null by position in the file; null when the draft did not only gain tables
     */
    public function __invoke(MigrationFile $migration, array $statements, VersionEntry $entry, array $columns): ?array
    {
        if ($migration->header?->state !== SchemaState::Draft || $entry->finishedAt === null) {
            return null;
        }

        $tables = array_keys($migration->header->tables);
        $table = -1;
        $known = [];
        $added = [];
        foreach ($statements as $index => $statement) {
            $table += (int) preg_match(self::CREATE_TABLE, $statement);
            if (!isset($tables[$table]) || preg_match(self::ALLOWED, $statement) !== 1) {
                return null;
            }
            if (isset($columns[strtolower((string) $tables[$table])])) {
                $known[] = $statement;
            } else {
                $added[$index] = $statement;
            }
        }

        $onlyGainedTables = $added !== []
            && $table + 1 === count($tables)
            && count($known) === $entry->doneStatements
            && ($this->hashStatements)($known, $entry->doneStatements) === $entry->doneChecksum;

        return $onlyGainedTables ? $added : null;
    }
}
