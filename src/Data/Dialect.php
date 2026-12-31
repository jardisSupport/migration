<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Data;

/** SQL dialect of a database. The value is the PDO driver name; MariaDB reports and uses `mysql`. */
enum Dialect: string
{
    case MySql = 'mysql';
    case Postgres = 'pgsql';
    case Sqlite = 'sqlite';

    /** Directory name below `.jardis/.migrations`; packages use the driver name instead. */
    public function appDirectory(): string
    {
        return $this === self::Postgres ? 'postgres' : $this->value;
    }
}
