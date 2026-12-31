<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\File;

use Closure;
use JardisSupport\Migration\Exception\InvalidMigrationFile;

/** Refuses a directory whose name is no dialect: its files would never run and nobody would notice. */
final class CheckDialectDirectories
{
    /**
     * @param Closure(string): list<string> $listDirectory
     */
    public function __construct(private readonly Closure $listDirectory)
    {
    }

    /**
     * @param string $directory directory relative to the project root that holds one directory per dialect
     * @param list<string> $allowed
     * @throws InvalidMigrationFile
     */
    public function __invoke(string $projectRoot, string $directory, array $allowed): void
    {
        foreach (($this->listDirectory)($projectRoot . '/' . $directory) as $name) {
            $label = $directory . '/' . $name;
            if (
                !str_starts_with($name, '.')
                && !in_array($name, $allowed, true)
                && is_dir($projectRoot . '/' . $label)
            ) {
                throw new InvalidMigrationFile($label, sprintf(
                    'unknown directory, allowed: %s. Rename it or move it out of this directory.',
                    implode(', ', $allowed),
                ));
            }
        }
    }
}
