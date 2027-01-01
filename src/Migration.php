<?php

declare(strict_types=1);

namespace JardisSupport\Migration;

use Closure;
use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Data\MigrationResult;
use JardisSupport\Migration\Data\PlannedMigration;
use JardisSupport\Migration\Exception\InvalidMigrationFile;
use JardisSupport\Migration\Exception\MigrationFailed;
use JardisSupport\Migration\Exception\MigrationRefused;
use JardisSupport\Migration\Handler\Check\CheckEntry;
use JardisSupport\Migration\Handler\Check\CheckRenumbering;
use JardisSupport\Migration\Handler\Check\DecideAdoption;
use JardisSupport\Migration\Handler\Check\FindAddedStatements;
use JardisSupport\Migration\Handler\Check\FindMissingFiles;
use JardisSupport\Migration\Handler\Check\RefuseDraft;
use JardisSupport\Migration\Handler\Check\RefuseForbiddenStatements;
use JardisSupport\Migration\Handler\Connection\CheckConnection;
use JardisSupport\Migration\Handler\Connection\EnableWal;
use JardisSupport\Migration\Handler\Connection\ResolveDialect;
use JardisSupport\Migration\Handler\Lock\LockMySql;
use JardisSupport\Migration\Handler\Lock\LockPostgres;
use JardisSupport\Migration\Handler\Lock\LockSqlite;
use JardisSupport\Migration\Handler\Lock\WaitUntil;
use JardisSupport\Migration\Handler\Run\PlanMigrations;
use JardisSupport\Migration\Handler\Run\RunInTransaction;
use JardisSupport\Migration\Handler\Run\RunStepwise;
use JardisSupport\Migration\Handler\Schema\ReadColumns;
use JardisSupport\Migration\Handler\Sql\HashStatements;
use JardisSupport\Migration\Handler\Version\BuildEntry;
use JardisSupport\Migration\Handler\Version\CreateVersionTable;
use JardisSupport\Migration\Handler\Version\ReadEntries;
use JardisSupport\Migration\Handler\Version\SaveEntry;
use PDO;
use PDOException;

/** Runs the migration files of a project exactly once in a database and stops when anything is unclear. */
final class Migration
{
    private readonly Dialect $dialect;
    private readonly MigrationFiles $files;
    private readonly Closure $checkConnection;
    private readonly Closure $refuseDraft;
    private readonly Closure $runLocked;
    private readonly Closure $readColumns;
    private readonly Closure $readEntries;
    private readonly Closure $checkRenumbering;
    private readonly Closure $findMissingFiles;
    private readonly Closure $planMigrations;
    private readonly Closure $enableWal;
    private readonly Closure $createVersionTable;
    private readonly Closure $runMigration;

    /**
     * @param bool $production refuses a draft schema
     * @param Closure(string): void $report receives one line of text per event
     * @param int $waitSeconds how long to wait for another process that migrates the same database
     * @throws MigrationRefused when the database is not supported
     */
    public function __construct(
        string $projectRoot,
        PDO $pdo,
        private readonly bool $production,
        private readonly Closure $report,
        int $waitSeconds = 60,
    ) {
        $this->dialect = (new ResolveDialect())($pdo);
        $this->files = new MigrationFiles($projectRoot, $this->dialect);
        $hashStatements = (new HashStatements())->__invoke(...);
        $waitUntil = (new WaitUntil($waitSeconds))->__invoke(...);
        $buildEntry = (new BuildEntry($hashStatements))->__invoke(...);
        $saveEntry = (new SaveEntry($pdo, $this->dialect))->__invoke(...);

        $this->checkConnection = (new CheckConnection($pdo, $this->dialect))->__invoke(...);
        $this->refuseDraft = (new RefuseDraft())->__invoke(...);
        $this->runLocked = match ($this->dialect) {
            Dialect::MySql => (new LockMySql($pdo, $waitSeconds))->__invoke(...),
            Dialect::Postgres => (new LockPostgres($pdo, $waitUntil))->__invoke(...),
            Dialect::Sqlite => (new LockSqlite($pdo, $waitSeconds))->__invoke(...),
        };
        $this->readColumns = (new ReadColumns($pdo, $this->dialect))->__invoke(...);
        $this->readEntries = (new ReadEntries($pdo))->__invoke(...);
        $this->checkRenumbering = (new CheckRenumbering())->__invoke(...);
        $this->findMissingFiles = (new FindMissingFiles())->__invoke(...);
        $this->planMigrations = (new PlanMigrations(
            $this->files->statements(...),
            (new FindAddedStatements($hashStatements))->__invoke(...),
            (new CheckEntry($hashStatements))->__invoke(...),
            (new RefuseForbiddenStatements())->__invoke(...),
            (new DecideAdoption())->__invoke(...),
        ))->__invoke(...);
        $this->enableWal = (new EnableWal($pdo, $waitUntil))->__invoke(...);
        $this->createVersionTable = (new CreateVersionTable($pdo, $this->dialect))->__invoke(...);
        $this->runMigration = $this->dialect === Dialect::MySql
            ? (new RunStepwise($pdo, $buildEntry, $saveEntry))->__invoke(...)
            : (new RunInTransaction($pdo, $this->dialect, $this->readEntries, $buildEntry, $saveEntry))->__invoke(...);
    }

    /**
     * Runs all files that have not run yet. Every check comes before the first statement.
     *
     * @throws InvalidMigrationFile when a file breaks the format
     * @throws MigrationRefused when a check fails; nothing has run
     * @throws MigrationFailed when a statement fails; the files before it are applied
     * @throws PDOException when the database fails outside of a migration file
     */
    public function run(): MigrationResult
    {
        ($this->checkConnection)();
        $migrations = $this->files->all();
        if ($this->production) {
            ($this->refuseDraft)($migrations);
        }

        return ($this->runLocked)(fn (): MigrationResult => $this->migrate($migrations));
    }

    /**
     * @param list<MigrationFile> $migrations
     */
    private function migrate(array $migrations): MigrationResult
    {
        $columns = ($this->readColumns)();
        $entries = isset($columns[CreateVersionTable::TABLE]) ? ($this->readEntries)() : [];
        ($this->checkRenumbering)($migrations, $entries);
        $missing = ($this->findMissingFiles)($migrations, $entries);
        $plan = ($this->planMigrations)($migrations, $entries, $columns);

        foreach ($missing as $file) {
            ($this->report)(sprintf('%s: has run, but the file no longer exists.', $file));
        }
        if ($plan !== [] && $this->dialect === Dialect::Sqlite) {
            ($this->enableWal)();
        }
        if ($plan !== []) {
            ($this->createVersionTable)();
        }

        return $this->apply($plan, array_map(static fn (MigrationFile $m): string => $m->file->label, $migrations));
    }

    /**
     * @param list<PlannedMigration> $plan
     * @param list<string> $labels all files
     */
    private function apply(array $plan, array $labels): MigrationResult
    {
        $applied = [];
        $adopted = [];
        foreach ($plan as $planned) {
            $label = $planned->migration->file->label;
            if (!($this->runMigration)($planned)) {
                ($this->report)(sprintf('%s: another process has run it.', $label));
            } elseif ($planned->adopted) {
                $adopted[] = $label;
                ($this->report)(sprintf('%s: recorded without running, the database has all its tables.', $label));
            } else {
                $applied[] = $label;
                ($this->report)(sprintf('%s: applied.', $label));
            }
        }

        return new MigrationResult($applied, array_values(array_diff($labels, $applied, $adopted)), $adopted);
    }
}
