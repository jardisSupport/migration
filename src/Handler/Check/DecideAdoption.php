<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Check;

use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Exception\MigrationRefused;
use JardisSupport\Migration\Handler\Version\CreateVersionTable;

/**
 * Decides about an initial schema that is not recorded: true when the database has all its tables and columns, false
 * when it has none of the tables.
 */
final class DecideAdoption
{
    /**
     * @param list<string> $statements
     * @param array<string, list<string>> $columns existing columns by table, in lower case
     * @throws MigrationRefused when the database has only a part, or nothing can be compared
     */
    public function __invoke(MigrationFile $migration, array $statements, array $columns): bool
    {
        $tables = $migration->header->tables ?? [];
        unset($columns[CreateVersionTable::TABLE]);
        if ($tables === []) {
            if ($statements !== [] && $columns !== []) {
                throw new MigrationRefused(sprintf(
                    '%s: the database already has tables, but the header names none to compare. Add its "-- table:" '
                    . 'lines or use an empty database.',
                    $migration->file->label,
                ));
            }

            return false;
        }
        if (array_intersect_key(array_change_key_case($tables), $columns) === []) {
            return false;
        }

        $missing = $this->missing($tables, $columns);
        if ($missing !== []) {
            throw new MigrationRefused(sprintf(
                "%s: the database has only a part of this schema. Missing:\n%s\nAdd what is missing or use an empty "
                . 'database. In development, "make db-reset" rebuilds the database and deletes its data.',
                $migration->file->label,
                implode("\n", $missing),
            ));
        }

        return true;
    }

    /**
     * @param array<int|string, list<string>> $tables a numeric name is an integer key
     * @param array<string, list<string>> $columns
     * @return list<string>
     */
    private function missing(array $tables, array $columns): array
    {
        $missing = [];
        foreach ($tables as $table => $names) {
            $existing = $columns[strtolower((string) $table)] ?? null;
            if ($existing === null) {
                $missing[] = 'table ' . $table;
                continue;
            }
            foreach ($names as $name) {
                if (!in_array(strtolower($name), $existing, true)) {
                    $missing[] = 'column ' . $table . '.' . $name;
                }
            }
        }

        return $missing;
    }
}
