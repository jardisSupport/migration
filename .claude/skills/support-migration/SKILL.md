---
name: support-migration
description: Run SQL migrations of a PHP application and its Jardis packages exactly once on MySQL, MariaDB, PostgreSQL and SQLite — file locations and format, result and exceptions, refusals, recovery after a failed run, adoption of existing databases.
user-invocable: false
zone: post-active
persona: C
prerequisites: [foundation-architecture]
next: []
---

# MIGRATION_COMPONENT_SKILL
> `jardissupport/migration` | NS: `JardisSupport\Migration` | plain PDO, no rollback, generates nothing | PHP 8.3+

## API
```php
new Migration(string $projectRoot, PDO $pdo, bool $production, Closure $report, int $waitSeconds = 60)
public function run(): Data\MigrationResult      // ->applied, ->skipped, ->adopted : list<string> paths

new MigrationFiles(string $projectRoot, Data\Dialect $dialect)      // reads files only, no database
public function all(): array                                        // list<MigrationFile> in run order
public function statements(Data\MigrationFile $migration): array    // list<string>
// enum Data\Dialect: MySql = 'mysql', Postgres = 'pgsql', Sqlite = 'sqlite'
```
- `$report`: `Closure(string): void`, one line per event. `$production`: refuses `state: draft`; the package reads no env variable.
- PDO: `ERRMODE_EXCEPTION`, no open transaction, `autocommit` on (MySQL, MariaDB). Driver `mysql` (also MariaDB), `pgsql`, `sqlite`.

## USAGE
```php
$result = (new Migration($projectRoot, $pdo, getenv('APP_ENV') === 'prod', static function (string $line): void {
    echo $line, PHP_EOL;
}))->run();
```
Run it at deployment or container start, before the application serves requests; let an exception end with a non-zero exit code.

## EXCEPTIONS (`JardisSupport\Migration\Exception`, all `RuntimeException`)
| Class | Meaning |
|---|---|
| `InvalidMigrationFile` (`$path`) | file or directory breaks the format; nothing ran |
| `MigrationRefused` | a check failed or the lock stayed taken; nothing ran. Constructor: unsupported driver |
| `MigrationFailed` (`$path`) | statement, transaction start or commit failed; earlier files are applied |

The message names the way out; show it unchanged. `PDOException` passes through for errors outside a file.

## FILES
| Source | Path |
|---|---|
| Application | `.jardis/.migrations/{mysql\|postgres\|sqlite}/{NNNN}_{name}.sql` |
| Package | `vendor/jardis*/<pkg>/resources/sql/{mysql\|pgsql\|sqlite}.sql` (no header) |
| Package | `vendor/jardis*/<pkg>/resources/migrations/{mysql\|pgsql\|sqlite}/{NNNN}_{name}.sql` |

- Order: packages by name (SQL file, then migrations), then application; within a directory by file name, bytewise.
- `.jardis/.migrations` MUST be in the application image; if it is missing the run succeeds with package files only.
- If any application dialect directory exists, the connected one must exist and contain `0001_schema.sql`. Any other non-hidden directory beside the dialects is refused (application: `postgres`, not `pgsql`; package: `pgsql`; never `mariadb`).
- Name: `^\d{4}_[a-z0-9-]+\.sql$`; hidden files ignored, other files refused.

## FORMAT
```sql
-- jardis-migration: 1
-- state: draft                      -- only app 0001_schema.sql: draft|fixed, required there
-- table: contact (id, name)         -- only app 0001_schema.sql: one line per table, unquoted

CREATE TABLE IF NOT EXISTS contact (id INTEGER PRIMARY KEY, name VARCHAR(50));
```
Later files: line 1, blank line, SQL. Refused statement starts: `USE PRAGMA BEGIN START TRANSACTION COMMIT END ROLLBACK ABORT SAVEPOINT RELEASE`, and `SET ... autocommit`. Also refused: quote or `/*` comment without its end, executable comments `/*! ... */` (MySQL, MariaDB). No `BEGIN ... END` bodies, no `DELIMITER`.

## RULES
- Never edit, rename or renumber a file that has run; add a new file. Checksum = body after the first blank line (header excluded).
- Exception: app `0001_schema.sql` with `state: draft` that ran completely may gain tables; only the statements of the missing tables run (`applied`); rows and later changes of existing tables stay. Requires: every statement starts with `CREATE TABLE IF NOT EXISTS`, `CREATE [UNIQUE] INDEX IF NOT EXISTS` or `COMMENT ON`; statements grouped by table in the order of the `-- table:` lines; statements of existing tables unchanged. Otherwise refused. MySQL, MariaDB: the earlier version entry stays until the last statement; after an error or interruption rerun, refused if any of the new tables already exists (drop them or rebuild the development database).
- Package `resources/sql/<driver>.sql`: unchanged after the first release (comment and blank lines excepted); new changes go to `resources/migrations/`.
- Version table `jardis_migration` (key: source, file name). Change it by hand only with the SQL from a refusal message.
- PostgreSQL, SQLite: one transaction per file, a failure leaves the file without effect.
- MySQL, MariaDB: progress per statement. After a reported error correct from that statement on and rerun. After an interrupted run: check the statement no longer runs, check whether its change exists, execute the matching `UPDATE` from the message, rerun. Session variables (`SET @x`) do not survive the continuation: no later statement may depend on one.
- Existing database: if `0001` is not recorded and all `-- table:` tables and columns exist (names only), it is recorded without running; only a part → refused; none → it runs. Package files always run.

## DOES NOT DO
- No rollback or down migrations; no generation (the Jardis Builder writes application migrations).
- No type, index or constraint comparison; no database creation; no CLI.
