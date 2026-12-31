<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\File;

use JardisSupport\Migration\Exception\InvalidMigrationFile;

/** Resolves symlinks and refuses anything that is not a regular file below the given boundary directory. */
final class ResolvePath
{
    /**
     * @throws InvalidMigrationFile
     */
    public function __invoke(string $path, string $boundary, string $label): string
    {
        $realBoundary = realpath($boundary);
        $real = realpath($path);
        if (
            $realBoundary === false
            || $real === false
            || !str_starts_with($real, $realBoundary . '/')
            || !is_file($real)
        ) {
            throw new InvalidMigrationFile($label, sprintf(
                'not a regular file inside %s. Replace it with the file itself.',
                $boundary,
            ));
        }

        return $real;
    }
}
