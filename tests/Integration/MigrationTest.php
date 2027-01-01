<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Tests\Integration;

use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Data\MigrationResult;
use JardisSupport\Migration\Exception\MigrationFailed;
use JardisSupport\Migration\Exception\MigrationRefused;
use JardisSupport\Migration\Migration;
use JardisSupport\Migration\Tests\Support\ProjectDirectory;
use JardisSupport\Migration\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** Every migration runs once, keeps the data, and stops when something is unclear, on all four databases. */
final class MigrationTest extends TestCase
{
    private const SCHEMA = '0001_schema.sql';
    private const PHONE = '0002_add-phone.sql';
    private const TABLES = "-- table: Contact (id, name)\n-- table: address (id)\n";
    private const CREATE = "CREATE TABLE IF NOT EXISTS contact (id INTEGER PRIMARY KEY, name VARCHAR(50));\n"
        . "CREATE TABLE IF NOT EXISTS address (id INTEGER PRIMARY KEY);\n";
    private const MORE_TABLES = "-- table: Account (id, email)\n" . self::TABLES;
    private const CREATE_ACCOUNT = "CREATE TABLE IF NOT EXISTS account (id INTEGER PRIMARY KEY, email VARCHAR(50));\n";
    private const ADD_PHONE = "ALTER TABLE contact ADD COLUMN phone VARCHAR(50);\n";
    private const THREE = "INSERT INTO contact (id, name) VALUES (2, 'two');\n%s;\n"
        . "INSERT INTO contact (id, name) VALUES (3, 'three');\n";

    private ProjectDirectory $project;
    private TestDatabase $database;
    private PDO $pdo;
    /** @var list<string> */
    private array $reported = [];

    protected function setUp(): void
    {
        $this->project = new ProjectDirectory();
    }

    protected function tearDown(): void
    {
        unset($this->pdo);
        $this->project->remove();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function databases(): array
    {
        return array_combine(TestDatabase::NAMES, array_map(static fn (string $n): array => [$n], TestDatabase::NAMES));
    }

    #[DataProvider('databases')]
    public function testRunsEveryFileOnceAndKeepsTheRows(string $name): void
    {
        $this->open($name);
        $driver = $this->database->dialect->value;
        $package = sprintf('vendor/jardisx/demo/resources/sql/%s.sql', $driver);
        $this->project->write($package, 'CREATE TABLE IF NOT EXISTS demo (id INTEGER PRIMARY KEY);');
        $this->schema('fixed');

        $first = $this->migrate(true);
        $this->pdo->exec("INSERT INTO contact (id, name) VALUES (1, 'one')");
        $second = $this->migrate(true);
        $this->later(self::PHONE, self::ADD_PHONE);
        $third = $this->migrate(true);
        $fourth = $this->migrate(true);

        $schema = $this->label(self::SCHEMA);
        $phone = $this->label(self::PHONE);
        self::assertEquals(new MigrationResult([$package, $schema], [], []), $first);
        self::assertEquals(new MigrationResult([], [$package, $schema], []), $second);
        self::assertEquals(new MigrationResult([$phone], [$package, $schema], []), $third);
        self::assertEquals(new MigrationResult([], [$package, $schema, $phone], []), $fourth);
        self::assertSame(["$package: applied.", "$schema: applied.", "$phone: applied."], $this->reported);
        self::assertSame([[1, 'one', null]], $this->rows('SELECT id, name, phone FROM contact'));

        $sameName = '0003_add-phone.sql';
        $this->later($sameName, "ALTER TABLE contact ADD COLUMN phone2 VARCHAR(50);\n");
        self::assertSame([$this->label($sameName)], $this->migrate(true)->applied);
        if ($name === 'sqlite') {
            self::assertSame([['wal']], $this->rows('PRAGMA journal_mode'));
        }
    }

    #[DataProvider('databases')]
    public function testTwoProcessesAtOnceRunEveryFileOnce(string $name): void
    {
        $this->open($name);
        $this->schema('draft');
        $this->later('0002_slow.sql', $this->database->slowTable('slow', 1) . ";\n");
        $this->later('0003_row.sql', "INSERT INTO address (id) VALUES (1);\n");

        $applied = $this->migrateInParallel('go');
        sort($applied);

        self::assertSame(array_map($this->label(...), [self::SCHEMA, '0002_slow.sql', '0003_row.sql']), $applied);
        self::assertCount(1, $this->rows('SELECT id FROM address'));

        $this->schema('draft', self::MORE_TABLES, self::CREATE_ACCOUNT . self::CREATE);
        $applied = $this->migrateInParallel('again');
        self::assertSame([$this->label(self::SCHEMA)], $applied, 'the draft with an added table runs once');
    }

    #[DataProvider('databases')]
    public function testDraftThatOnlyGainsATableCreatesItAndKeepsTheRows(string $name): void
    {
        $this->open($name);
        $index = "CREATE INDEX IF NOT EXISTS %1\$s_%2\$s ON %1\$s (%2\$s);\n";
        $old = self::CREATE . ($this->isMySql() ? '' : sprintf($index, 'address', 'id'));
        $account = $this->isMySql()
            ? str_replace('50));', '50), INDEX account_email (email));', self::CREATE_ACCOUNT)
            : self::CREATE_ACCOUNT . sprintf($index, 'account', 'email');
        $this->schema('draft', self::TABLES, $old);
        $this->migrate();
        $this->pdo->exec("INSERT INTO contact (id, name) VALUES (1, 'one')");
        $this->schema('draft', self::MORE_TABLES, $account . $old);

        $result = $this->migrate();

        $schema = $this->label(self::SCHEMA);
        self::assertEquals(new MigrationResult([$schema], [], []), $result);
        self::assertSame([[1, 'one']], $this->rows('SELECT id, name FROM contact'));
        self::assertSame([], $this->rows('SELECT id, email FROM account'));
        self::assertCount(1, $this->rows(match ($this->database->dialect) {
            Dialect::MySql => "SHOW INDEX FROM account WHERE Key_name = 'account_email'",
            Dialect::Postgres => "SELECT 1 FROM pg_indexes WHERE indexname = 'account_email'",
            Dialect::Sqlite => "SELECT 1 FROM sqlite_master WHERE type = 'index' AND name = 'account_email'",
        }));
        $state = $this->state($this->pdo);
        self::assertEquals(new MigrationResult([], [$schema], []), $this->migrate());
        self::assertSame($state, $this->state($this->pdo));
        self::assertSame(["$schema: applied.", "$schema: applied."], $this->reported);
    }

    #[DataProvider('databases')]
    public function testFailedAddedTableKeepsTheProofForTheCorrectedDraft(string $name): void
    {
        $this->open($name);
        $this->schema('draft');
        $this->migrate();
        $this->pdo->exec("INSERT INTO contact (id, name) VALUES (1, 'one')");
        $before = $this->state($this->pdo);
        $this->schema('draft', self::MORE_TABLES, str_replace('50));', '50),);', self::CREATE_ACCOUNT) . self::CREATE);

        self::assertStringContainsString('statement 1 failed', $this->failure(MigrationFailed::class));
        self::assertSame($before, $this->state($this->pdo));

        $this->schema('draft', self::MORE_TABLES, self::CREATE_ACCOUNT . self::CREATE);
        self::assertSame([$this->label(self::SCHEMA)], $this->migrate()->applied);
        self::assertSame([[1, 'one']], $this->rows('SELECT id, name FROM contact'));
        self::assertSame([], $this->rows('SELECT id, email FROM account'));
    }

    /** The added table comes second, so the failed run has got past the first statement. */
    #[DataProvider('databases')]
    public function testFailedLaterAddedTableStillRefusesAChangedOldTable(string $name): void
    {
        $this->open($name);
        $zone = "CREATE TABLE IF NOT EXISTS zone (id INTEGER PRIMARY KEY, name VARCHAR(50));\n";
        $address = "CREATE TABLE IF NOT EXISTS address (id INTEGER PRIMARY KEY);\n";
        $tables = "-- table: address (id)\n%s-- table: zone (id, name)\n";
        $added = sprintf($tables, "-- table: account (id, email)\n");
        $this->schema('draft', sprintf($tables, ''), $address . $zone);
        $this->migrate();
        $this->pdo->exec("INSERT INTO zone (id, name) VALUES (1, 'one')");
        $before = $this->state($this->pdo);
        $wrong = str_replace('50));', '50),);', self::CREATE_ACCOUNT);
        $this->schema('draft', $added, $address . $wrong . $zone);

        $message = $this->failure(MigrationFailed::class);
        self::assertStringContainsString('statement 2 failed', $message);
        self::assertStringNotContainsString('continues there', $message);
        if ($this->isMySql()) {
            self::assertStringContainsString('make db-reset', $message);
        }

        $this->schema('draft', $added, $address . self::CREATE_ACCOUNT . str_replace('50', '80', $zone));
        self::assertStringContainsString('was changed afterwards', $this->failure(MigrationRefused::class));
        self::assertSame($before, $this->state($this->pdo));
        self::assertSame([[1, 'one']], $this->rows('SELECT id, name FROM zone'));

        $this->schema('draft', $added, $address . self::CREATE_ACCOUNT . $zone);
        self::assertSame([$this->label(self::SCHEMA)], $this->migrate()->applied);
        self::assertSame([[1, 'one']], $this->rows('SELECT id, name FROM zone'));
    }

    /** The values are no longer unique, so running the old statement again would fail. */
    #[TestWith(['postgres'])]
    #[TestWith(['sqlite'])]
    public function testAddedTableLeavesLaterMigrationsOfTheOldTablesAlone(string $name): void
    {
        $this->open($name);
        $old = self::CREATE . "CREATE UNIQUE INDEX IF NOT EXISTS contact_name ON contact (name);\n";
        $this->schema('draft', self::TABLES, $old);
        $this->later('0002_drop.sql', "DROP INDEX contact_name;\n");
        $this->migrate();
        $this->pdo->exec("INSERT INTO contact (id, name) VALUES (1, 'same'), (2, 'same')");
        $this->schema('draft', self::MORE_TABLES, self::CREATE_ACCOUNT . $old);

        self::assertSame([$this->label(self::SCHEMA)], $this->migrate()->applied);
        self::assertSame([], $this->rows('SELECT id, email FROM account'));
        self::assertSame([], $this->rows($name === 'postgres'
            ? "SELECT 1 FROM pg_indexes WHERE indexname = 'contact_name'"
            : "SELECT 1 FROM sqlite_master WHERE name = 'contact_name'"));
        self::assertSame([], $this->migrate()->applied);
    }

    #[TestWith(['mysql'])]
    #[TestWith(['mariadb'])]
    public function testKilledProcessKeepsTheProofWhileTablesAreAdded(string $name): void
    {
        $this->open($name);
        $this->schema('draft');
        $this->migrate();
        $entry = $this->rows('SELECT * FROM jardis_migration');
        $slow = str_replace('TABLE', 'TABLE IF NOT EXISTS', $this->database->slowTable('slow', 4)) . ";\n";
        $tables = "-- table: account (id, email)\n-- table: slow (x)\n" . self::TABLES;
        $added = self::CREATE_ACCOUNT . $slow;
        $this->schema('draft', $tables, $added . self::CREATE);
        $this->migrateAndKill();

        self::assertSame($entry, $this->rows('SELECT * FROM jardis_migration'));
        self::assertCount(1, $this->rows("SHOW TABLES LIKE 'account'"));
        $message = $this->failure(MigrationRefused::class);
        self::assertStringContainsString('was changed afterwards', $message, 'a part of the new tables exists');
        self::assertStringContainsString('make db-reset', $message);

        $this->pdo->exec('DROP TABLE IF EXISTS account, slow');
        $this->schema('draft', $tables, $added . str_replace('50', '80', self::CREATE));
        self::assertStringContainsString('was changed afterwards', $this->failure(MigrationRefused::class));
        self::assertSame($entry, $this->rows('SELECT * FROM jardis_migration'));

        $this->schema('draft', $tables, $added . self::CREATE);
        self::assertSame([$this->label(self::SCHEMA)], $this->migrate()->applied);
    }

    #[DataProvider('databases')]
    public function testFailedStatementContinuesOrLeavesNothing(string $name): void
    {
        $this->open($name);
        $this->schema('draft');
        $this->migrate();
        $this->later('0002_three.sql', sprintf(self::THREE, 'INSERT INTO nowhere (id) VALUES (1)'));

        $message = $this->failure(MigrationFailed::class);
        self::assertStringContainsString($this->label('0002_three.sql') . ': statement 2 failed', $message);
        self::assertStringContainsString('INSERT INTO nowhere (id) VALUES (1)', $message);
        $isStepwise = $this->database->dialect === Dialect::MySql;
        self::assertSame($isStepwise ? [[2]] : [], $this->rows('SELECT id FROM contact ORDER BY id'));

        $corrected = sprintf(self::THREE, 'INSERT INTO address (id) VALUES (1)');
        if ($isStepwise) {
            $this->later('0002_three.sql', str_replace("'two'", "'2'", $corrected));
            self::assertStringContainsString('ran up to statement 1', $this->failure(MigrationRefused::class));
            unlink($this->project->root . '/' . $this->label('0002_three.sql'));
            self::assertStringContainsString('Restore the file', $this->failure(MigrationRefused::class));
        }
        $this->later('0002_three.sql', "-- corrected\n" . $corrected);
        self::assertSame([$this->label('0002_three.sql')], $this->migrate()->applied);
        self::assertSame([[2], [3]], $this->rows('SELECT id FROM contact ORDER BY id'));
        self::assertSame([[1]], $this->rows('SELECT id FROM address'));
        self::assertSame([], $this->migrate()->applied);
    }

    #[DataProvider('databases')]
    public function testFailedFirstStatementLeavesTheFileFree(string $name): void
    {
        $this->open($name);
        $this->schema('draft');
        $this->migrate();
        $this->later('0002_wrong.sql', "INSERT INTO nowhere (id) VALUES (1);\n");
        $this->failure(MigrationFailed::class);

        unlink($this->project->root . '/' . $this->label('0002_wrong.sql'));
        $this->later('0003_wrong.sql', "INSERT INTO address (id) VALUES (1);\n");

        self::assertSame([$this->label('0003_wrong.sql')], $this->migrate()->applied);
    }

    /**
     * MySQL and MariaDB stop and print the SQL for both answers; the other databases have rolled back.
     */
    #[DataProvider('databases')]
    public function testKilledProcessStopsTheNextRunWhereTheOutcomeIsUnknown(string $name): void
    {
        $this->open($name);
        $this->schema('draft');
        $this->migrate();
        $slow = $this->database->slowTable('slow', 4);
        $this->later('0002_slow.sql', "INSERT INTO address (id) VALUES (1);\n$slow;\nINSERT INTO address (id) VALUES (2);\n");
        $this->migrateAndKill();

        if ($this->database->dialect === Dialect::MySql) {
            $message = $this->failure(MigrationRefused::class);
            self::assertStringContainsString($this->label('0002_slow.sql'), $message);
            self::assertStringContainsString("inside statement 2, its outcome is unknown:\n$slow\n", $message);
            self::assertSame($message, $this->failure(MigrationRefused::class), 'it stops until someone has decided');
            self::assertSame(2, preg_match_all('/^UPDATE .*;$/m', $message, $match));
            // The server finishes the statement of a killed client; the undone change stands for the other answer.
            self::assertCount(1, $this->rows("SHOW TABLES LIKE 'slow'"));
            if ($name === 'mariadb') {
                $this->pdo->exec('DROP TABLE slow');
            }
            $this->pdo->exec($match[0][$name === 'mariadb' ? 1 : 0]);
        }
        self::assertSame([$this->label('0002_slow.sql')], $this->migrate()->applied);
        self::assertSame([[1], [2]], $this->rows('SELECT id FROM address ORDER BY id'));
        self::assertCount(1, $this->rows('SELECT x FROM slow'));
    }

    #[DataProvider('databases')]
    public function testStopsWhenAnotherProcessKeepsTheLock(string $name): void
    {
        $this->open($name);
        $this->schema('draft');
        $other = $this->database->connect();
        $inner = null;
        if ($name === 'sqlite') {
            $other->exec('BEGIN IMMEDIATE');
            self::assertStringContainsString('stayed locked', $this->failure(MigrationRefused::class));
            $other->exec('COMMIT');
        } else {
            $run = function () use ($other, &$inner): void {
                $inner = $this->failure(MigrationRefused::class, $other);
            };
            (new Migration($this->project->root, $this->pdo, false, $run))->run();
            self::assertStringContainsString('Another migration is still running', (string) $inner);
        }

        $stillConnected = $this->pdo;
        $this->pdo = $other;
        $after = $this->migrate();
        self::assertSame([$this->label(self::SCHEMA)], [...$after->applied, ...$after->skipped]);
        unset($stillConnected);
    }

    #[DataProvider('databases')]
    public function testStatementsWithResultRowsRunLikeAnyOther(string $name): void
    {
        $this->open($name);
        $this->schema('draft');
        $this->later('0002_rows.sql', "INSERT INTO address (id) VALUES (1), (2);\nSELECT id FROM address;\n"
            . "INSERT INTO contact (id, name) VALUES (1, 'a ? :b');\n");
        $expected = [$this->label(self::SCHEMA), $this->label('0002_rows.sql')];
        self::assertSame($expected, $this->migrate()->applied);
        self::assertSame([[1, 'a ? :b']], $this->rows('SELECT id, name FROM contact'));
        if ($this->database->dialect !== Dialect::MySql) {
            return;
        }

        $this->pdo->exec('DROP PROCEDURE IF EXISTS rows_then_error');
        $this->pdo->exec('CREATE PROCEDURE rows_then_error() BEGIN SELECT 1; INSERT INTO nowhere VALUES (1); END');
        $rows = "ANALYZE TABLE address;\nPREPARE p FROM 'SELECT id FROM address';\nEXECUTE p;\n"
            . "DEALLOCATE PREPARE p;\nCREATE TABLE made%1\$d (id INTEGER);\n%2\$s;\n";
        foreach (['0003_a.sql' => true, '0004_b.sql' => false] as $file => $isEmulated) {
            $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, $isEmulated);
            $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $isEmulated);
            $number = (int) $isEmulated;
            $this->later($file, sprintf($rows, $number, 'CALL rows_then_error()'));
            self::assertStringContainsString('statement 6 failed', $this->failure(MigrationFailed::class));
            $this->later($file, sprintf($rows, $number, 'SELECT id FROM address'));
            self::assertSame([$this->label($file)], $this->migrate()->applied);
            self::assertCount(0, $this->rows("SELECT id FROM made$number"));
        }
        $this->pdo->exec('DROP PROCEDURE rows_then_error');
    }

    /**
     * Each case prepares a database and files; the run must stop with the message and change nothing.
     *
     * @return array<string, array{0: \Closure(self): void, 1: list<string>, 2?: bool, 3?: list<string>}>
     */
    public static function refusals(): array
    {
        $path = '/' . self::SCHEMA . ': ';
        $autocommit = [];
        $forms = ['set autocommit=0', 'SET GLOBAL autocommit = 1', 'SET @x = 1, @@session.autocommit := 0'];
        foreach ($forms as $form) {
            $autocommit[$form] = [static function (self $t) use ($form): void {
                $t->schema('draft');
                $t->later(self::PHONE, self::ADD_PHONE . $form . ";\n");
            }, ['/' . self::PHONE . ': statement 2 is not allowed', $form]];
        }

        return $autocommit + [
            'draft in production' => [static fn (self $t) => $t->schema('draft'), [$path, 'still a draft'], true],
            'file changed after it ran' => [static function (self $t): void {
                $t->schema('draft');
                $t->migrate();
                $t->schema('draft', self::TABLES, self::CREATE . "\n");
                $t->later(self::PHONE, self::ADD_PHONE);
            }, [$path, 'ran in this database and was changed', 'make db-reset']],
            'draft gains a table and changes an old column' => [static function (self $t): void {
                $t->schema('draft');
                $t->migrate();
                $changed = str_replace('name VARCHAR(50)', 'name VARCHAR(80)', self::CREATE);
                $t->schema('draft', self::MORE_TABLES, self::CREATE_ACCOUNT . $changed);
            }, [$path, 'ran in this database and was changed', 'make db-reset']],
            'draft with rows gains a table' => [static function (self $t): void {
                $rows = "INSERT INTO address (id) VALUES (1);\n";
                $t->schema('draft', self::TABLES, self::CREATE . $rows);
                $t->migrate();
                $t->schema('draft', self::MORE_TABLES, self::CREATE_ACCOUNT . self::CREATE . $rows);
            }, [$path, 'ran in this database and was changed', 'make db-reset']],
            'draft gains a table and the header names one more' => [static function (self $t): void {
                $t->schema('draft');
                $t->migrate();
                $t->schema('draft', self::MORE_TABLES . "-- table: zone (id)\n", self::CREATE_ACCOUNT . self::CREATE);
            }, [$path, 'ran in this database and was changed', 'make db-reset']],
            'fixed schema gains a table' => [static function (self $t): void {
                $t->schema('fixed');
                $t->migrate();
                $t->schema('fixed', self::MORE_TABLES, self::CREATE_ACCOUNT . self::CREATE);
            }, [$path, 'ran in this database and was changed', 'make db-reset']],
            'file renumbered after it ran' => [static function (self $t): void {
                $t->schema('draft');
                $t->later(self::PHONE, self::ADD_PHONE);
                $t->migrate();
                rename(
                    $t->project->root . '/' . $t->label(self::PHONE),
                    $t->project->root . '/' . $t->label('0003_add-phone.sql'),
                );
            }, ['/0003_add-phone.sql: ', 'ran in this database as ' . self::PHONE, 'make db-reset']],
            'file renamed after it ran' => [static function (self $t): void {
                $t->schema('draft');
                $t->later(self::PHONE, self::ADD_PHONE);
                $t->migrate();
                rename(
                    $t->project->root . '/' . $t->label(self::PHONE),
                    $t->project->root . '/' . $t->label('0002_phone.sql'),
                );
            }, ['/0002_phone.sql: ', 'ran in this database as ' . self::PHONE, 'make db-reset']],
            'table with a numeric name is missing' => [static function (self $t): void {
                $t->pdo->exec('CREATE TABLE contact (id INTEGER PRIMARY KEY)');
                $t->schema('draft', "-- table: contact (id)\n-- table: 123 (id)\n");
            }, [$path, "Missing:\ntable 123\n"]],
            'only a part of the tables' => [static function (self $t): void {
                $t->pdo->exec('CREATE TABLE contact (id INTEGER PRIMARY KEY)');
                $t->schema('draft');
            }, [$path, "Missing:\ncolumn Contact.name\ntable address\n"]],
            'tables, but none in the header' => [static function (self $t): void {
                $t->pdo->exec('CREATE TABLE contact (id INTEGER PRIMARY KEY)');
                $t->schema('draft', '');
            }, [$path, 'the header names none']],
            'transaction statement' => [static function (self $t): void {
                $t->schema('draft');
                $t->later(self::PHONE, self::ADD_PHONE . "commit;\n");
            }, ['/' . self::PHONE . ': statement 2 is not allowed', 'commit']],
            'hidden SQL errors' => [static function (self $t): void {
                $t->schema('draft');
                $t->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
            }, ['hides SQL errors']],
            'open transaction' => [static function (self $t): void {
                $t->schema('draft');
                $t->pdo->beginTransaction();
            }, ['open transaction']],
            'autocommit off' => [static function (self $t): void {
                $t->schema('draft');
                $t->pdo->exec('SET autocommit = 0');
            }, ['autocommit'], false, ['mysql', 'mariadb']],
        ];
    }

    /**
     * @param \Closure(self): void $prepare
     * @param list<string> $texts
     * @param list<string> $names databases the case applies to
     */
    #[DataProvider('refusals')]
    public function testRefusesBeforeAnythingRuns(
        \Closure $prepare,
        array $texts,
        bool $production = false,
        array $names = TestDatabase::NAMES,
    ): void {
        foreach ($names as $name) {
            $this->tearDown();
            $this->setUp();
            $this->open($name);
            $prepare($this);
            $observer = $this->database->connect();
            $before = $this->state($observer);

            $message = $this->failure(MigrationRefused::class, null, $production);

            foreach ($texts as $text) {
                self::assertStringContainsString($text, $message, $name);
            }
            self::assertSame($before, $this->state($observer), $name);
        }
    }

    #[DataProvider('databases')]
    public function testAdoptsACompleteDatabaseAndReportsAMissingFile(string $name): void
    {
        $this->open($name);
        $this->pdo->exec('CREATE TABLE contact (id INTEGER PRIMARY KEY, NAME VARCHAR(50), extra INTEGER)');
        $this->pdo->exec('CREATE TABLE address (id INTEGER PRIMARY KEY)');
        $this->pdo->exec("INSERT INTO contact (id, name) VALUES (1, 'one')");
        $this->schema('fixed', self::TABLES, "CREATE TABLE contact (id INTEGER);\n");
        $this->later(self::PHONE, self::ADD_PHONE);

        $result = $this->migrate(true);
        unlink($this->project->root . '/' . $this->label(self::PHONE));
        $second = $this->migrate(true);

        $schema = $this->label(self::SCHEMA);
        self::assertEquals(new MigrationResult([$this->label(self::PHONE)], [], [$schema]), $result);
        self::assertEquals(new MigrationResult([], [$schema], []), $second);
        self::assertSame([[1, 'one', null]], $this->rows('SELECT id, name, phone FROM contact'));
        self::assertSame([
            "$schema: recorded without running, the database has all its tables.",
            $this->label(self::PHONE) . ': applied.',
            'app/' . self::PHONE . ': has run, but the file no longer exists.',
        ], $this->reported);
    }

    private function open(string $name): void
    {
        $this->database = new TestDatabase($name, $this->project->root . '/test.sqlite');
        $this->pdo = $this->database->connect();
        $this->database->clear($this->pdo);
    }

    private function migrate(bool $production = false): MigrationResult
    {
        return $this->migration($this->pdo, $production)->run();
    }

    private function migration(PDO $pdo, bool $production, int $waitSeconds = 30): Migration
    {
        return new Migration($this->project->root, $pdo, $production, function (string $line): void {
            $this->reported[] = $line;
        }, $waitSeconds);
    }

    /**
     * @param class-string<\Throwable> $class
     */
    private function failure(string $class, ?PDO $pdo = null, bool $production = false): string
    {
        try {
            $this->migration($pdo ?? $this->pdo, $production, $pdo !== null || !$this->isServer() ? 1 : 30)->run();
        } catch (MigrationRefused | MigrationFailed $exception) {
            self::assertInstanceOf($class, $exception, $exception->getMessage());

            return $exception->getMessage();
        }
        self::fail('the run did not stop');
    }

    private function isMySql(): bool
    {
        return $this->database->dialect === Dialect::MySql;
    }

    private function isServer(): bool
    {
        return $this->database->dialect !== Dialect::Sqlite;
    }

    private function schema(string $state, string $tables = self::TABLES, string $body = self::CREATE): void
    {
        $this->project->write(
            $this->label(self::SCHEMA),
            "-- jardis-migration: 1\n-- state: $state\n$tables\n$body",
        );
    }

    private function later(string $fileName, string $body): void
    {
        $this->project->write($this->label($fileName), "-- jardis-migration: 1\n\n" . $body);
    }

    private function label(string $fileName): string
    {
        return '.jardis/.migrations/' . $this->database->dialect->appDirectory() . '/' . $fileName;
    }

    /**
     * @return list<string> the files that three processes applied together
     */
    private function migrateInParallel(string $startFile): array
    {
        $processes = [$this->start($startFile), $this->start($startFile), $this->start($startFile)];
        usleep(300_000);
        $this->project->write($startFile, '');
        $applied = [];
        foreach ($processes as [$process, $output]) {
            $text = (string) stream_get_contents($output);
            self::assertSame(0, proc_close($process), $text);
            array_push($applied, ...json_decode($text, true, 512, JSON_THROW_ON_ERROR));
        }

        return $applied;
    }

    private function migrateAndKill(): void
    {
        [$process] = $this->start('go');
        $this->project->write('go', '');
        usleep(1_500_000);
        self::assertTrue(proc_get_status($process)['running'], 'the process ended before it was killed');
        proc_terminate($process, SIGKILL);
        proc_close($process);
    }

    /**
     * @return array{0: resource, 1: resource} process and its output
     */
    private function start(string $startFile): array
    {
        $script = dirname(__DIR__) . '/Support/migrate.php';
        $root = $this->project->root;
        $process = proc_open(
            [PHP_BINARY, $script, $this->database->name, $root, $root . '/' . $startFile],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
        );
        self::assertIsResource($process);

        return [$process, $pipes[1]];
    }

    /**
     * @return list<list<mixed>>
     */
    private function rows(string $sql): array
    {
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_NUM);
    }

    /**
     * @return array<mixed> tables with their columns, and the version table
     */
    private function state(PDO $pdo): array
    {
        $columns = (new \JardisSupport\Migration\Handler\Schema\ReadColumns($pdo, $this->database->dialect))();
        $entries = isset($columns['jardis_migration'])
            ? $pdo->query('SELECT * FROM jardis_migration')->fetchAll(PDO::FETCH_NUM)
            : [];

        return [$columns, $entries];
    }
}
