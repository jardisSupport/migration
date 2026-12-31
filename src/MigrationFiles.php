<?php

declare(strict_types=1);

namespace JardisSupport\Migration;

use Closure;
use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Exception\InvalidMigrationFile;
use JardisSupport\Migration\Handler\File\CheckDialectDirectories;
use JardisSupport\Migration\Handler\File\FindAppFiles;
use JardisSupport\Migration\Handler\File\FindPackageFiles;
use JardisSupport\Migration\Handler\File\ListDirectory;
use JardisSupport\Migration\Handler\File\ListMigrations;
use JardisSupport\Migration\Handler\File\ParseHeader;
use JardisSupport\Migration\Handler\File\ReadMigration;
use JardisSupport\Migration\Handler\File\ResolvePath;
use JardisSupport\Migration\Handler\Sql\SplitStatements;

/** The migration files of one project for one SQL dialect. Reads files only, never a database. */
final class MigrationFiles
{
    private readonly Closure $findPackageFiles;
    private readonly Closure $findAppFiles;
    private readonly Closure $readMigration;
    private readonly Closure $splitStatements;

    public function __construct(private readonly string $projectRoot, private readonly Dialect $dialect)
    {
        $listDirectory = (new ListDirectory())->__invoke(...);
        $resolvePath = (new ResolvePath())->__invoke(...);
        $listMigrations = (new ListMigrations($listDirectory, $resolvePath))->__invoke(...);
        $checkDirectories = (new CheckDialectDirectories($listDirectory))->__invoke(...);
        $parseHeader = (new ParseHeader())->__invoke(...);

        $this->findPackageFiles = (new FindPackageFiles(
            $listDirectory,
            $resolvePath,
            $listMigrations,
            $checkDirectories,
        ))->__invoke(...);
        $this->findAppFiles = (new FindAppFiles($listMigrations, $checkDirectories))->__invoke(...);
        $this->readMigration = (new ReadMigration($parseHeader))->__invoke(...);
        $this->splitStatements = (new SplitStatements())->__invoke(...);
    }

    /**
     * Every file in the order it runs: packages by name, then the application. All files are read and checked
     * before the first is returned.
     *
     * @return list<MigrationFile>
     * @throws InvalidMigrationFile
     */
    public function all(): array
    {
        $packageFiles = ($this->findPackageFiles)($this->projectRoot, $this->dialect);
        $appFiles = ($this->findAppFiles)($this->projectRoot, $this->dialect);

        return array_map($this->readMigration, [...$packageFiles, ...$appFiles]);
    }

    /**
     * @return list<string> the statements of the file without comments and without the closing `;`
     * @throws InvalidMigrationFile when a part of the text would be lost
     */
    public function statements(MigrationFile $migration): array
    {
        return ($this->splitStatements)($migration->body, $this->dialect, $migration->file->label);
    }
}
