<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Schema;

use JardisSupport\Migration\Data\Dialect;
use PDO;

/** Tables and views of the current database or schema with their columns, all names in lower case. */
final class ReadColumns
{
    private const MYSQL = 'SELECT table_name, column_name FROM information_schema.columns '
        . 'WHERE table_schema = DATABASE()';
    private const POSTGRES = 'SELECT c.relname, a.attname FROM pg_catalog.pg_class c '
        . 'JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace '
        . 'LEFT JOIN pg_catalog.pg_attribute a ON a.attrelid = c.oid AND a.attnum > 0 AND NOT a.attisdropped '
        . "WHERE n.nspname = current_schema() AND c.relkind IN ('r', 'p', 'v', 'm', 'f')";
    private const SQLITE = 'SELECT m.name, c.name FROM sqlite_master m JOIN pragma_table_xinfo(m.name) c '
        . "WHERE m.type IN ('table', 'view') AND m.name NOT LIKE 'sqlite\\_%' ESCAPE '\\'";

    public function __construct(private readonly PDO $pdo, private readonly Dialect $dialect)
    {
    }

    /**
     * @return array<string, list<string>> column names by table name
     */
    public function __invoke(): array
    {
        $statement = $this->pdo->query(match ($this->dialect) {
            Dialect::MySql => self::MYSQL,
            Dialect::Postgres => self::POSTGRES,
            Dialect::Sqlite => self::SQLITE,
        });

        $tables = [];
        foreach ($statement === false ? [] : $statement->fetchAll(PDO::FETCH_NUM) as [$table, $column]) {
            $tables[strtolower((string) $table)][] = strtolower((string) $column);
        }

        return $tables;
    }
}
