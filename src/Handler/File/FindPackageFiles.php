<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\File;

use Closure;
use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Data\LocatedFile;
use JardisSupport\Migration\Exception\InvalidMigrationFile;

/** Files the installed Jardis packages ship: per package its SQL file first, then its migrations. */
final class FindPackageFiles
{
    /**
     * @param Closure(string): list<string> $listDirectory
     * @param Closure(string, string, string): string $resolvePath
     * @param Closure(string, string, string, string): list<LocatedFile> $listMigrations
     * @param Closure(string, string, list<string>): void $checkDirectories
     */
    public function __construct(
        private readonly Closure $listDirectory,
        private readonly Closure $resolvePath,
        private readonly Closure $listMigrations,
        private readonly Closure $checkDirectories,
    ) {
    }

    /**
     * @return list<LocatedFile>
     * @throws InvalidMigrationFile
     */
    public function __invoke(string $projectRoot, Dialect $dialect): array
    {
        $files = [];
        foreach (($this->listDirectory)($projectRoot . '/vendor') as $vendor) {
            if (!str_starts_with($vendor, 'jardis')) {
                continue;
            }
            foreach (($this->listDirectory)($projectRoot . '/vendor/' . $vendor) as $package) {
                array_push($files, ...$this->filesOf($projectRoot, $vendor . '/' . $package, $dialect));
            }
        }

        return $files;
    }

    /**
     * The package directory itself may be a symlink (Composer path repository); its files must stay inside it.
     *
     * @return list<LocatedFile>
     */
    private function filesOf(string $projectRoot, string $source, Dialect $dialect): array
    {
        $boundary = $projectRoot . '/vendor/' . $source;
        $resources = 'vendor/' . $source . '/resources';
        $fileName = $dialect->value . '.sql';
        $label = $resources . '/sql/' . $fileName;

        $files = [];
        if (is_file($projectRoot . '/' . $label) || is_link($projectRoot . '/' . $label)) {
            $path = ($this->resolvePath)($projectRoot . '/' . $label, $boundary, $label);
            $files[] = new LocatedFile($source, $fileName, $path, $label, null);
        }
        $migrations = $resources . '/migrations';
        ($this->checkDirectories)($projectRoot, $migrations, array_column(Dialect::cases(), 'value'));
        $directory = $migrations . '/' . $dialect->value;

        return [...$files, ...($this->listMigrations)($projectRoot, $directory, $boundary, $source)];
    }
}
