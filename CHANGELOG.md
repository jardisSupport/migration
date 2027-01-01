# Changelog

All notable changes to `jardissupport/migration` are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versioning follows [SemVer](https://semver.org/).

## [Unreleased]

## [0.1.1] - 2027-01-01

### Changed

- **A draft schema may gain tables after it has run.** When `0001_schema.sql` has `state: draft` and the only change is
  added tables, the run executes the statements of these tables and keeps all rows; before, every change was refused. Any
  other change, and any change of a `fixed` schema, is still refused with the same message. The earlier version entry
  stays until all new tables exist. When a run on MySQL or MariaDB stopped with some of them created, the next one refuses
  the file: drop the new tables or rebuild the development database.

## [0.1.0] - 2026-12-31

### Added

- **`Migration($projectRoot, $pdo, $production, $report, $waitSeconds = 60)->run(): MigrationResult`** — runs the SQL
  migrations of the installed Jardis packages and of the application exactly once on MySQL, MariaDB, PostgreSQL and
  SQLite. All checks come before the first statement.
- **Refusals instead of silent loss:** unknown dialect directories, quotes and comments without their end, executable
  comments (`/*! ... */`), and a connection with `autocommit` off (MySQL, MariaDB).
- **File locations:** `vendor/jardis*/<package>/resources/sql/<driver>.sql`, `resources/migrations/<driver>/` of a
  package, and `.jardis/.migrations/{mysql|postgres|sqlite}/` of the application. File format version 1.
- **Version table `jardis_migration`** with checksums; changed, renumbered, renamed and partly run files are refused.
- **Parallel starts:** session lock (MySQL, MariaDB, PostgreSQL), transaction per file (SQLite).
- **Failure handling:** one transaction per file on PostgreSQL and SQLite; progress per statement on MySQL and MariaDB,
  with the SQL to continue after an interrupted run.
- **Adoption of existing databases** by the `-- table:` lines of `0001_schema.sql`.
- **`MigrationFiles($projectRoot, $dialect)`** — reads and checks the files without a database (`all()`, `statements()`).
- **Exceptions** `InvalidMigrationFile`, `MigrationRefused`, `MigrationFailed`.
- Skill `support-migration` for AI-assisted development.
