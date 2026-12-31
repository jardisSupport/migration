<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\File;

use Closure;
use JardisSupport\Migration\Data\LocatedFile;
use JardisSupport\Migration\Exception\InvalidMigrationFile;

/** Files `{NNNN}_{name}.sql` of one migration directory in the order they run. Hidden files are ignored. */
final class ListMigrations
{
    /**
     * @param Closure(string): list<string> $listDirectory
     * @param Closure(string, string, string): string $resolvePath
     */
    public function __construct(
        private readonly Closure $listDirectory,
        private readonly Closure $resolvePath,
    ) {
    }

    /**
     * @param string $directory directory relative to the project root
     * @param string $boundary directory the files must not leave
     * @return list<LocatedFile>
     * @throws InvalidMigrationFile
     */
    public function __invoke(string $projectRoot, string $directory, string $boundary, string $source): array
    {
        $files = [];
        foreach (($this->listDirectory)($projectRoot . '/' . $directory) as $fileName) {
            if (str_starts_with($fileName, '.')) {
                continue;
            }
            $label = $directory . '/' . $fileName;
            if (preg_match('/^\d{4}_([a-z0-9-]+)\.sql$/D', $fileName, $match) !== 1) {
                throw new InvalidMigrationFile(
                    $label,
                    'invalid file name. Rename it to {NNNN}_{name}.sql with four digits and a name of a-z, 0-9 and -, '
                    . 'or move it out of this directory.',
                );
            }
            $path = ($this->resolvePath)($projectRoot . '/' . $label, $boundary, $label);
            $files[] = new LocatedFile($source, $fileName, $path, $label, $match[1]);
        }

        return $files;
    }
}
