<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Check;

use Closure;
use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Data\SchemaState;
use JardisSupport\Migration\Data\VersionEntry;

/**
 * Tells whether a changed draft that has run completely gained tables and nothing else: without the statements of the
 * tables the database does not have, exactly the statements that ran must remain. Such a file can run again.
 */
final class AddsOnlyTables
{
    private const CREATE_TABLE = '/^CREATE\s+TABLE\b/i';
    private const REPEATABLE = '/^(?:CREATE\s+(?:TABLE|(?:UNIQUE\s+)?INDEX)\s+IF\s+NOT\s+EXISTS|COMMENT\s+ON)\b/i';

    /**
     * @param Closure(list<string>, int): string $hashStatements
     */
    public function __construct(private readonly Closure $hashStatements)
    {
    }

    /**
     * @param list<string> $statements
     * @param array<string, list<string>> $columns existing columns by table, in lower case
     */
    public function __invoke(MigrationFile $migration, array $statements, VersionEntry $entry, array $columns): bool
    {
        if ($migration->header?->state !== SchemaState::Draft || $entry->finishedAt === null) {
            return false;
        }
        $tables = array_keys($migration->header->tables);
        $blocks = $this->blocks($statements);
        if ($blocks === null || count($blocks) !== count($tables)) {
            return false;
        }

        $known = [];
        foreach ($blocks as $index => $block) {
            if (isset($columns[strtolower((string) $tables[$index])])) {
                array_push($known, ...$block);
            }
        }

        return count($known) < count($statements)
            && count($known) === $entry->doneStatements
            && ($this->hashStatements)($known, $entry->doneStatements) === $entry->doneChecksum;
    }

    /**
     * Statements by table, in the order of the header: each CREATE TABLE starts the next table.
     *
     * @param list<string> $statements
     * @return list<non-empty-list<string>>|null null when a statement belongs to no table or must not run twice
     */
    private function blocks(array $statements): ?array
    {
        $blocks = [];
        foreach ($statements as $statement) {
            $isTable = preg_match(self::CREATE_TABLE, $statement) === 1;
            if (preg_match(self::REPEATABLE, $statement) !== 1 || (!$isTable && $blocks === [])) {
                return null;
            }
            if ($isTable) {
                $blocks[] = [$statement];
            } else {
                $blocks[count($blocks) - 1][] = $statement;
            }
        }

        return $blocks;
    }
}
