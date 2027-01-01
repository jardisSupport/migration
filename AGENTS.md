# jardissupport/migration

Runs the SQL migrations of a PHP application and its Jardis packages exactly once on MySQL, MariaDB, PostgreSQL and SQLite — version table, checksums, guard against parallel starts, adoption of existing databases. No rollback, no migration generation (the Jardis Builder writes the application's files), no framework coupling. Two Orchestrators following the Closure-Orchestrator Pattern: `Migration`, `MigrationFiles`.

## Usage essentials

- **Strict Orchestrator Pattern:** `Migration` and `MigrationFiles` in `src/` compose Closures from `src/Handler/{Category}/` via `->__invoke(...)` binding in the constructor.
- **Call:** `(new Migration($projectRoot, $pdo, $production, $report, $waitSeconds = 60))->run(): MigrationResult` (`applied`, `skipped`, `adopted`: lists of paths). `$report` is `Closure(string): void`; `$production = true` refuses `state: draft`; the package reads no environment variable. PDO needs `ERRMODE_EXCEPTION` and no open transaction.
- **Exceptions:** `InvalidMigrationFile` (format; nothing ran), `MigrationRefused` (check failed; nothing ran; also thrown by the constructor for an unsupported driver), `MigrationFailed` (a statement failed; earlier files are applied). Do not swallow them: fail the deployment.
- **Files:** application `.jardis/.migrations/{mysql|postgres|sqlite}/{NNNN}_{name}.sql` (must be part of the application image; a missing folder is no error), packages `vendor/jardis*/*/resources/sql/{mysql|pgsql|sqlite}.sql` and `resources/migrations/{mysql|pgsql|sqlite}/`. Packages run first.
- **Format:** line 1 `-- jardis-migration: 1`, header, blank line, SQL with `;`. `-- state: draft|fixed` and `-- table: name (col, col)` only in the application's `0001_schema.sql`.
- **Never change a file that has run** — add a new one. Only exception: a `state: draft` schema may gain tables; the run creates them and keeps all rows, any other change is refused. A package's `resources/sql/<driver>.sql` stays unchanged after its first release (comment and blank lines excepted).
- **On failure:** PostgreSQL/SQLite roll the file back. MySQL/MariaDB keep earlier statements: correct from the failed statement on; after an interrupted run follow the `UPDATE` statements in the message.

## Full reference

https://docs.jardis.io/en/support/migration
