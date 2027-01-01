# Jardis Migration

![Build Status](https://github.com/jardisSupport/migration/actions/workflows/ci.yml/badge.svg)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE.md)
[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D8.3-777BB4.svg)](https://www.php.net/)
[![PHPStan Level](https://img.shields.io/badge/PHPStan-Level%208-brightgreen.svg)](phpstan.neon)
[![PSR-12](https://img.shields.io/badge/Code%20Style-PSR--12-blue.svg)](phpcs.xml)

> Part of **[Jardis](https://jardis.io)** — the Domain-Driven Design platform for PHP. You model your domain; Jardis generates the production-ready hexagonal code (DTOs, Command/Query handlers, repositories, persistence). This package is part of the open-source foundation that generated code runs on.

**Runs the SQL migrations of an application and its Jardis packages exactly once.** Plain SQL files, a version table with checksums, a guard against parallel starts and adoption of existing databases, for MySQL, MariaDB, PostgreSQL and SQLite. Every check comes before the first statement; when something is unclear, the run stops and the message says what to do.

---

## Why This Package?

- **One call** — `new Migration(...)->run()` at deployment or container start
- **Plain SQL** — no PHP migration classes, no DSL
- **Package tables included** — installed Jardis packages ship their SQL, the run picks it up
- **Stops instead of guessing** — changed, renamed or half-run files are refused; only a draft schema may [gain tables](#adding-tables-to-a-draft)
- **MySQL, MariaDB, PostgreSQL, SQLite** — over a plain `PDO` connection

---

## Installation

```bash
composer require jardissupport/migration
```

Requires PHP >= 8.3, `ext-pdo` and the PDO driver of your database.

---

## Quick Start

`migrate.php` in the project root:

```php
<?php

declare(strict_types=1);

use JardisSupport\Migration\Exception\InvalidMigrationFile;
use JardisSupport\Migration\Exception\MigrationFailed;
use JardisSupport\Migration\Exception\MigrationRefused;
use JardisSupport\Migration\Migration;

require __DIR__ . '/vendor/autoload.php';

$projectRoot = __DIR__;                                    // holds .jardis/ and vendor/
$pdo = new PDO('sqlite:' . $projectRoot . '/app.sqlite');  // or a mysql: / pgsql: DSN
$production = getenv('APP_ENV') === 'prod';                // refuses a draft schema
$report = static function (string $line): void {
    echo $line, PHP_EOL;
};

try {
    $result = (new Migration($projectRoot, $pdo, $production, $report))->run();
    printf(
        "applied %d, skipped %d, adopted %d\n",
        count($result->applied),
        count($result->skipped),
        count($result->adopted),
    );
} catch (InvalidMigrationFile | MigrationRefused | MigrationFailed $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
```

With the file `.jardis/.migrations/sqlite/0001_schema.sql`

```sql
-- jardis-migration: 1
-- state: draft
-- table: contact (id, name)

CREATE TABLE IF NOT EXISTS contact (id INTEGER PRIMARY KEY, name VARCHAR(50) NOT NULL);
```

the first run prints

```
.jardis/.migrations/sqlite/0001_schema.sql: applied.
applied 1, skipped 0, adopted 0
```

and every further run prints `applied 0, skipped 1, adopted 0`.

### Constructor

```php
new Migration(
    string $projectRoot,
    PDO $pdo,
    bool $production,        // true: refuses a schema with "state: draft"
    Closure $report,         // Closure(string): void, one line of text per event
    int $waitSeconds = 60,   // how long to wait for another process migrating the same database
)
```

The package reads no environment variable; you decide what "production" is. The connection must use `PDO::ERRMODE_EXCEPTION` (the PHP default) and must not have an open transaction. On MySQL and MariaDB `autocommit` must be on (the default); with it off, everything would be lost when the connection ends. The dialect follows from the PDO driver name: `mysql` (MySQL and MariaDB), `pgsql`, `sqlite`.

---

## Result

`run()` returns a `Data\MigrationResult`. Each list holds file paths relative to the project, in run order.

| Property | Content |
|---|---|
| `applied` | files that ran now, including a draft that [gained tables](#adding-tables-to-a-draft) |
| `skipped` | files that had run before, or that another process ran in the meantime |
| `adopted` | files recorded without running, because the database already has their tables |

The `$report` closure receives these lines:

```
<path>: applied.
<path>: recorded without running, the database has all its tables.
<path>: another process has run it.
<source>/<file name>: has run, but the file no longer exists.
```

## Exceptions

| Exception (`JardisSupport\Migration\Exception`) | Thrown when | State of the database |
|---|---|---|
| `InvalidMigrationFile` (`$path`) | a file or directory breaks the format | nothing has run |
| `MigrationRefused` | a check fails, the lock is not free, the driver is not supported (thrown by the constructor) | nothing has run |
| `MigrationFailed` (`$path`, previous `PDOException`) | a statement fails; on PostgreSQL and SQLite also the start of the transaction or the commit | the files before it are applied, see [When a Statement Fails](#when-a-statement-fails) |

All three extend `RuntimeException`. A `PDOException` passes through when the database fails outside of a migration file.

---

## Where the Files Live

| Source | Location | Directory names |
|---|---|---|
| Installed packages | `vendor/jardis*/<package>/resources/sql/<driver>.sql` | `mysql`, `pgsql`, `sqlite` |
| Installed packages | `vendor/jardis*/<package>/resources/migrations/<driver>/{NNNN}_{name}.sql` | `mysql`, `pgsql`, `sqlite` |
| Application | `.jardis/.migrations/<dialect>/{NNNN}_{name}.sql` | `mysql`, **`postgres`**, `sqlite` |

MariaDB reads `mysql`.

> **Ship `.jardis/.migrations` in the image of your application.** It lies outside `src/`. If it is missing, there is no error: the run only executes the package files (and reports the application files it has run before as missing). Check your `Dockerfile` and `.dockerignore`.

**Run order:** first the packages (vendor directories starting with `jardis`, vendors and packages by name; per package `resources/sql/<driver>.sql`, then its migrations), then the application. Within a directory the file names are sorted byte by byte.

**Supported dialects of an application:** an existing dialect directory means "this database is supported". As soon as one of the three exists, the one of the connected database must exist too, and it must contain `0001_schema.sql`, the initial schema. Any other directory next to them is refused (`pgsql` or `mariadb`, for example), and so is one in `resources/migrations/` of a package that is not `mysql`, `pgsql` or `sqlite`; hidden directories are ignored.

---

## File Format

Header, one blank line, SQL. UTF-8; CRLF is read as LF.

`0001_schema.sql` of the application:

```sql
-- jardis-migration: 1
-- state: draft
-- table: contact (id, tenant_id, first_name)
-- table: address (id, contact_id)

CREATE TABLE IF NOT EXISTS contact (...);
CREATE TABLE IF NOT EXISTS address (...);
```

Every other file, application or package (`resources/sql/<driver>.sql` excepted):

```sql
-- jardis-migration: 1

ALTER TABLE contact ADD COLUMN phone VARCHAR(50);
```

- Line 1 is always `-- jardis-migration: 1`, the format version.
- `-- state: draft|fixed` is required in `0001_schema.sql` of the application and allowed nowhere else. A draft still changes with the model and is refused in production.
- `-- table: name (column, column)` names a table of the initial schema, once per table, names unquoted, columns separated by `, `. The lines are used to [adopt an existing database](#adopting-an-existing-database).
- Any other header line is an error.
- File names are four digits, `_`, a name of `a-z`, `0-9` and `-`, then `.sql`. Hidden files are ignored; any other file in a migration directory is refused.
- Files must be regular files; a symlink must not lead out of the project (application files) or out of the package (package files).

**Statements** end with `;`. Comments are dropped, and a `;` inside quoted text or a comment does not split (dollar quotes and `E'...'` in PostgreSQL; backslash escapes and `#` comments in MySQL/MariaDB). A statement starting with `USE`, `PRAGMA`, `BEGIN`, `START TRANSACTION`, `COMMIT`, `END`, `ROLLBACK`, `ABORT`, `SAVEPOINT` or `RELEASE` is refused, and so is a `SET` of `autocommit`.

A quote or `/*` comment without its end is refused, and for MySQL and MariaDB also an executable comment (`/*! ... */`, `/*M! ... */`), as mysqldump writes them: write its content as plain SQL. Result rows of a statement are read and dropped.

**Session variables:** on MySQL and MariaDB a run that continues after a failure uses a new connection and does not repeat the finished statements, so a variable set earlier in the file (`SET @x = ...`) is gone; do not let later statements depend on one.

**Checksum:** sha256 over everything after the first blank line. The header does not count, so changing `state` from `draft` to `fixed` keeps existing databases valid.

---

## What It Checks and When It Stops

All of this happens before the first statement runs.

| Situation | Outcome |
|---|---|
| connection without `ERRMODE_EXCEPTION`, with an open transaction, or with `autocommit` off (MySQL, MariaDB) | refused |
| broken file name, header, encoding, symlink; quote or comment without its end; executable comment; unknown directory next to the dialects; dialect directory or `0001_schema.sql` missing | `InvalidMigrationFile` |
| `$production` and `state: draft` | refused |
| another process is migrating longer than `$waitSeconds` | refused (SQLite can also report `MigrationFailed`, "could not start") |
| a file that has run was changed | refused, except a draft that only [gained tables](#adding-tables-to-a-draft) |
| a new file has the name of a recorded file under another number, or its unchanged content under another name, and that file is gone | refused |
| a forbidden statement in a file that has not finished | refused |
| a file that ran only in part no longer exists | refused |
| a file that ran completely no longer exists | reported, the run goes on |
| the database has only a part of the initial schema | refused, lists what is missing |

In development, the messages suggest `make db-reset`; that target belongs to your project, not to this package, and deletes data.

**Version table:** `jardis_migration`, created by the first run that has something to do. Its key is source (`app` or `vendor/package`) and file name.

**Parallel starts:** MySQL/MariaDB and PostgreSQL take a session lock for the whole run. SQLite locks with the transaction of each file and reads the version table again inside it. The first run with work to do switches a SQLite database to WAL mode, which it keeps.

---

## Adding Tables to a Draft

While `0001_schema.sql` says `state: draft`, it may gain tables after it has run completely. The run then creates them and keeps all rows. It does so only when all of this holds; otherwise the changed file is refused:

- At least one table of the `-- table:` lines is missing in the database.
- Without the statements of the missing tables, the file has exactly the statements that ran before. A changed, moved or removed statement of an existing table is refused. Comments do not count.
- Every statement starts with `CREATE TABLE IF NOT EXISTS`, `CREATE [UNIQUE] INDEX IF NOT EXISTS` or `COMMENT ON`, because the whole file runs again.
- The statements stand table by table, in the order of the `-- table:` lines: each `CREATE TABLE` starts the next table, its indexes and comments follow.

The file is reported as `applied`, and its version entry gets the new checksum. A `fixed` schema never runs again; new tables go into a new migration.

When a statement fails in such a run on MySQL or MariaDB, the earlier version entry comes back. Correct the file and start again; it is checked as above and runs from the start. If the failed run has already created an added table, the next run refuses the file: rebuild the development database, or drop that table and start again.

When the process dies inside statement 1 of such a run and you answer "Change is not there", the next run refuses because the database has only a part of the schema; create the missing table by hand.

---

## When a Statement Fails

### PostgreSQL and SQLite

Each file runs in one transaction together with its version entry: all of it or nothing. After an error or an interrupted process the file has changed nothing. Correct it and start again.

### MySQL and MariaDB

Every schema change commits at once, so the run records its progress statement by statement.

- **The database reports an error** in statement n: statements 1 to n-1 stay. Correct the file **from statement n on** and start again; the run continues there. Changing an earlier statement is refused. A draft that [gained tables](#adding-tables-to-a-draft) starts over instead.
- **The process or the connection dies** inside statement n: nobody knows the outcome. The next start refuses and prints the statement and two `UPDATE` statements for `jardis_migration`.

Procedure after an interrupted run:

1. Make sure the statement no longer runs on the server (a server may finish the statement of a client that is gone).
2. Look in the database whether its change is there.
3. Execute the matching `UPDATE` from the message: "Change is there, go on behind it" or "Change is not there, run it again".
4. Start the migration again.

---

## Adopting an Existing Database

When `0001_schema.sql` is not recorded yet, the run compares its `-- table:` lines with the database (table and column names, case-insensitive, views included):

| The database has | Outcome |
|---|---|
| none of the named tables | the file runs |
| all named tables with all named columns | recorded without running (`adopted`); later files run normally |
| some of them | refused, the message lists the missing tables and columns |
| tables, but the header names none while the file has statements | refused |

Only names are compared, not types, indexes or constraints. Extra tables and columns do not matter. Package files are not adopted: they run, so they must tolerate existing tables (`IF NOT EXISTS`).

---

## For Package Authors

A Jardis package ships its tables as `resources/sql/<driver>.sql` (no header), which counts as its first migration.

**After the first release, do not change `resources/sql/<driver>.sql` any more** (comment lines and blank lines excepted): every database that has run it would be refused. Indentation does not count either; a comment at the end of a SQL line or a `/* */` comment on a shared line does.

Add everything new as `resources/migrations/<driver>/{NNNN}_{name}.sql` in the format above (version line only, no `state`, no `table`).

---

## What This Package Does NOT Do

- **No rollback** — there are no down migrations
- **No generation** — it writes no migrations; the Jardis Builder writes those of an application
- **No schema comparison** beyond the table and column names used for adoption
- **No compound statements** — the splitter knows no `BEGIN ... END` blocks and no `DELIMITER`, so triggers or procedures with such a body do not run (PostgreSQL dollar-quoted bodies do)
- **No database creation**, no connection handling, no command line tool, no seed mechanism
- **No check of what a statement does** — apart from the forbidden statements above, your SQL runs as written

---

## Development

```bash
cp .env.example .env    # One-time setup
make install             # Install dependencies
make phpunit             # Run tests (starts MariaDB, MySQL and PostgreSQL services; SQLite needs no service)
make phpstan             # Static analysis (Level 8)
make phpcs               # Coding standards (PSR-12)
```

---

## Documentation

Full documentation, guides, and API reference:

**[docs.jardis.io/en/support/migration](https://docs.jardis.io/en/support/migration)**

---

## License

[MIT License](LICENSE.md) — free for any use, including commercial.

<!-- BEGIN jardis/dev-skills README block — do not edit by hand -->
## AI-Assisted Development

This package ships with a skill for Claude Code, Cursor, Continue, and Aider. Install it in your consuming project:

```bash
composer require --dev jardis/dev-skills
```

More details: <https://docs.jardis.io/en/skills>
<!-- END jardis/dev-skills README block -->
