<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Tests\Integration;

use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Data\SchemaState;
use JardisSupport\Migration\Exception\InvalidMigrationFile;
use JardisSupport\Migration\MigrationFiles;
use JardisSupport\Migration\Tests\Support\ProjectDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Rules of the file format for location, order, header and checksum, on real files. */
final class MigrationFilesTest extends TestCase
{
    private const APP = '.jardis/.migrations/';
    private const SCHEMA = self::APP . 'sqlite/0001_schema.sql';
    private const LATER = self::APP . 'sqlite/0002_add-phone.sql';
    private const PACKAGE = 'vendor/jardisx/demo/resources/';
    private const VERSION = "-- jardis-migration: 1\n";
    private const BODY = "CREATE TABLE a (id INT);\n\nCREATE TABLE b (id INT);\n";

    private ProjectDirectory $project;

    protected function setUp(): void
    {
        $this->project = new ProjectDirectory();
    }

    protected function tearDown(): void
    {
        $this->project->remove();
    }

    /**
     * @return array<string, array{0: Dialect, 1: list<string>, 2: list<string>}>
     */
    public static function locations(): array
    {
        $all = [
            self::APP . 'mysql/0001_schema.sql',
            self::APP . 'postgres/0001_schema.sql',
            self::APP . 'sqlite/0001_schema.sql',
            self::PACKAGE . 'sql/mysql.sql',
            self::PACKAGE . 'sql/pgsql.sql',
            self::PACKAGE . 'sql/sqlite.sql',
            self::PACKAGE . 'migrations/mysql/0002_m.sql',
            self::PACKAGE . 'migrations/pgsql/0002_p.sql',
            self::PACKAGE . 'migrations/sqlite/0002_s.sql',
        ];

        return [
            'MySQL and MariaDB' => [Dialect::MySql, $all, [
                'jardisx/demo mysql.sql', 'jardisx/demo 0002_m.sql', 'app 0001_schema.sql',
            ]],
            'PostgreSQL' => [Dialect::Postgres, $all, [
                'jardisx/demo pgsql.sql', 'jardisx/demo 0002_p.sql', 'app 0001_schema.sql',
            ]],
            'SQLite' => [Dialect::Sqlite, $all, [
                'jardisx/demo sqlite.sql', 'jardisx/demo 0002_s.sql', 'app 0001_schema.sql',
            ]],
            'byte order of the whole file name, a number may repeat' => [Dialect::Sqlite, [
                self::APP . 'sqlite/0010_a.sql',
                self::APP . 'sqlite/0002_b.sql',
                self::APP . 'sqlite/0002_a-b.sql',
                self::APP . 'sqlite/0002_a.sql',
                self::APP . 'sqlite/0001_schema.sql',
            ], ['app 0001_schema.sql', 'app 0002_a-b.sql', 'app 0002_a.sql', 'app 0002_b.sql', 'app 0010_a.sql']],
            'packages by name, other vendors ignored' => [Dialect::Sqlite, [
                'vendor/jardisz/a/resources/sql/sqlite.sql',
                'vendor/jardisx/b/resources/sql/sqlite.sql',
                'vendor/jardisx/a/resources/sql/sqlite.sql',
                'vendor/acme/a/resources/sql/sqlite.sql',
            ], ['jardisx/a sqlite.sql', 'jardisx/b sqlite.sql', 'jardisz/a sqlite.sql']],
            'hidden files are ignored' => [Dialect::Sqlite, [
                self::APP . 'sqlite/.DS_Store',
                self::APP . 'sqlite/0001_schema.sql',
                self::PACKAGE . 'migrations/sqlite/.DS_Store',
                self::APP . '.git/x',
                self::APP . 'README.md',
            ], ['app 0001_schema.sql']],
            'package without the dialect is skipped' => [Dialect::Sqlite, [self::PACKAGE . 'sql/mysql.sql'], []],
            'nothing there' => [Dialect::Sqlite, [], []],
        ];
    }

    /**
     * @param list<string> $paths
     * @param list<string> $expected
     */
    #[DataProvider('locations')]
    public function testFindsFilesInRunOrderWithTheirSource(Dialect $dialect, array $paths, array $expected): void
    {
        foreach ($paths as $path) {
            $header = str_ends_with($path, '0001_schema.sql') ? "-- state: draft\n" : '';
            $this->project->write($path, self::VERSION . $header . "\n" . self::BODY);
        }

        $found = array_map(
            static fn (MigrationFile $migration): string => $migration->file->source . ' ' . $migration->file->fileName,
            $this->read($dialect),
        );

        self::assertSame($expected, $found);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidFileNames(): array
    {
        return [
            'three digits' => ['001_schema.sql'],
            'five digits' => ['00001_schema.sql'],
            'no name' => ['0002_.sql'],
            'upper case' => ['0002_Phone.sql'],
            'underscore in the name' => ['0002_add_phone.sql'],
            'other extension' => ['0002_phone.sql.bak'],
        ];
    }

    #[DataProvider('invalidFileNames')]
    public function testInvalidFileNameIsRefused(string $fileName): void
    {
        $this->project->write(self::APP . 'sqlite/' . $fileName, self::VERSION . "\n" . self::BODY);

        $this->assertRefused(self::APP . 'sqlite/' . $fileName, 'Rename it to {NNNN}_{name}.sql');
    }

    public function testMissingDialectNamesTheSupportedOnes(): void
    {
        $this->project->directory(self::APP . 'mysql');
        $this->project->directory(self::APP . 'postgres');

        $this->assertRefused('.jardis/.migrations', 'no migrations for sqlite, supported: mysql, postgres.');
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function unknownDirectories(): array
    {
        return [
            'driver name in the application' => [self::APP . 'pgsql', 'mysql, postgres, sqlite'],
            'MariaDB in the application' => [self::APP . 'mariadb', 'mysql, postgres, sqlite'],
            'application name in a package' => [self::PACKAGE . 'migrations/postgres', 'mysql, pgsql, sqlite'],
        ];
    }

    #[DataProvider('unknownDirectories')]
    public function testDirectoryOfNoDialectIsRefused(string $directory, string $allowed): void
    {
        $this->project->directory($directory);
        $this->assertRefused($directory, $allowed);

        $this->project->write(self::SCHEMA, self::VERSION . "-- state: draft\n\n" . self::BODY);
        $this->assertRefused($directory, $allowed);
    }

    public function testMissingInitialSchemaIsRefused(): void
    {
        $this->project->write(self::LATER, self::VERSION . "\n" . self::BODY);

        $this->assertRefused(dirname(self::LATER), '0001_schema.sql is missing');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function linkedFiles(): array
    {
        return [
            'application' => [self::LATER],
            'package SQL' => [self::PACKAGE . 'sql/sqlite.sql'],
            'package migration' => [self::PACKAGE . 'migrations/sqlite/0002_x.sql'],
        ];
    }

    #[DataProvider('linkedFiles')]
    public function testSymlinkLeavingTheProjectOrPackageIsRefused(string $link): void
    {
        $outside = new ProjectDirectory();
        try {
            $outside->write('evil.sql', self::VERSION . "\n" . self::BODY);
            $this->project->link($outside->root . '/evil.sql', $link);

            $this->assertRefused($link, 'not a regular file inside');
        } finally {
            $outside->remove();
        }
    }

    #[DataProvider('linkedFiles')]
    public function testDanglingSymlinkIsRefused(string $link): void
    {
        $this->project->link($this->project->root . '/gone.sql', $link);

        $this->assertRefused($link, 'not a regular file inside');
    }

    public function testSymlinkedPackageDirectoryIsAccepted(): void
    {
        $package = new ProjectDirectory();
        try {
            $package->write('resources/sql/sqlite.sql', self::BODY);
            $this->project->link($package->root, 'vendor/jardisx/linked');

            $migrations = $this->read();

            self::assertCount(1, $migrations);
            self::assertSame('jardisx/linked', $migrations[0]->file->source);
            self::assertSame('vendor/jardisx/linked/resources/sql/sqlite.sql', $migrations[0]->file->label);
        } finally {
            $package->remove();
        }
    }

    public function testUnreadableDirectoryAndFileAreRefused(): void
    {
        $this->write(self::LATER, self::VERSION . "\n" . self::BODY);
        if (posix_geteuid() === 0) {
            self::markTestSkipped('permissions are not enforced for root');
        }

        chmod($this->project->root . '/' . self::LATER, 0000);
        $this->assertRefused(self::LATER, 'cannot read the file');
        chmod($this->project->root . '/' . dirname(self::LATER), 0000);
        $this->assertRefused(dirname(self::LATER), 'cannot read the directory');
    }

    public function testReadsHeaderAndBodyOfTheInitialSchema(): void
    {
        $this->project->write(self::SCHEMA, self::VERSION . "-- state: fixed\n-- table: b (id, tenant_id)\n"
            . "-- table: a (id)\n\n" . self::BODY);

        $files = new MigrationFiles($this->project->root, Dialect::Sqlite);
        $migration = $files->all()[0];

        self::assertSame('schema', $migration->file->name);
        self::assertSame(1, $migration->header?->formatVersion);
        self::assertSame(SchemaState::Fixed, $migration->header->state);
        self::assertSame(['b' => ['id', 'tenant_id'], 'a' => ['id']], $migration->header->tables);
        self::assertSame(self::BODY, $migration->body);
        self::assertSame(['CREATE TABLE a (id INT)', 'CREATE TABLE b (id INT)'], $files->statements($migration));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function invalidContents(): array
    {
        $draft = self::VERSION . "-- state: draft\n";
        $later = 'This file takes only the version line';

        return [
            'no version line' => [self::LATER, "\n" . self::BODY, 'line 1 must be'],
            'version not in line 1' => [self::SCHEMA, "-- state: draft\n" . self::VERSION . "\n", 'line 1 must be'],
            'byte order mark' => [self::LATER, "\xEF\xBB\xBF" . self::VERSION . "\n", 'line 1 must be'],
            'unknown version' => [self::LATER, "-- jardis-migration: 2\n\n", 'unknown format version 2, supported: 1'],
            'unknown key' => [self::SCHEMA, $draft . "-- author: me\n\n", 'invalid header line "-- author: me"'],
            'no blank line' => [self::LATER, self::VERSION . 'CREATE TABLE a (id INT);', 'no blank line'],
            'SQL right below the header' => [self::LATER, self::VERSION . self::BODY, $later],
            'header only' => [self::LATER, self::VERSION, 'no blank line'],
            'no state' => [self::SCHEMA, self::VERSION . "-- table: a (id)\n\n", 'no state in the header'],
            'unknown state' => [self::SCHEMA, self::VERSION . "-- state: open\n\n", 'invalid header line'],
            'state twice' => [self::SCHEMA, $draft . "-- state: fixed\n\n", 'invalid header line'],
            'quoted table' => [self::SCHEMA, $draft . "-- table: \"a\" (id)\n\n", 'names unquoted'],
            'table without columns' => [self::SCHEMA, $draft . "-- table: a\n\n", 'invalid header line'],
            'table twice' => [self::SCHEMA, $draft . "-- table: a (id)\n-- table: a (x)\n\n", 'once per table'],
            'state in a later file' => [self::LATER, $draft . "\n", $later],
            'table in a later file' => [self::LATER, self::VERSION . "-- table: a (id)\n\n", $later],
            'state in a package file' => [self::PACKAGE . 'migrations/sqlite/0001_schema.sql', $draft . "\n", $later],
            'not UTF-8' => [self::LATER, self::VERSION . "\n-- \xE4\n", 'not valid UTF-8'],
        ];
    }

    #[DataProvider('invalidContents')]
    public function testInvalidContentIsRefused(string $path, string $content, string $problem): void
    {
        $this->write($path, $content);

        $this->assertRefused($path, $problem);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function checksums(): array
    {
        $draft = self::VERSION . "-- state: draft\n\n" . self::BODY;
        $fixed = self::VERSION . "-- state: fixed\n-- table: a (id)\n\n" . self::BODY;
        $package = self::PACKAGE . 'sql/sqlite.sql';

        return [
            'draft' => [self::SCHEMA, $draft, self::BODY],
            'fixed' => [self::SCHEMA, $fixed, self::BODY],
            'CRLF' => [self::SCHEMA, str_replace("\n", "\r\n", $draft), self::BODY],
            'later file' => [self::LATER, self::VERSION . "\n" . self::BODY, self::BODY],
            'package SQL without comment lines' => [$package, "-- Table\n\nA\n  -- key\n  b;\n", "A\nb;"],
            'package SQL with CRLF' => [$package, "A;\r\n\r\nB;\r\n", "A;\nB;"],
        ];
    }

    #[DataProvider('checksums')]
    public function testChecksumCoversTheBodyWithLfLineEnds(string $path, string $content, string $hashed): void
    {
        $this->write($path, $content);

        $migrations = $this->read();
        $migration = end($migrations);

        self::assertNotFalse($migration);

        self::assertSame(hash('sha256', $hashed), $migration->checksum);
        $package = $path === self::PACKAGE . 'sql/sqlite.sql';
        self::assertSame($package ? str_replace("\r\n", "\n", $content) : $hashed, $migration->body);
        self::assertSame($package, $migration->header === null);
    }

    /** A later file is valid only next to an initial schema. */
    private function write(string $path, string $content): void
    {
        if ($path === self::LATER) {
            $this->project->write(self::SCHEMA, self::VERSION . "-- state: draft\n\n" . self::BODY);
        }
        $this->project->write($path, $content);
    }

    /**
     * @return list<MigrationFile>
     */
    private function read(Dialect $dialect = Dialect::Sqlite): array
    {
        return (new MigrationFiles($this->project->root, $dialect))->all();
    }

    private function assertRefused(string $path, string $problem): void
    {
        try {
            $this->read();
        } catch (InvalidMigrationFile $e) {
            self::assertStringEndsWith($path, $e->path);
            self::assertStringContainsString($path . ': ', $e->getMessage());
            self::assertStringContainsString($problem, $e->getMessage());

            return;
        }
        self::fail('no InvalidMigrationFile for ' . $path);
    }
}
