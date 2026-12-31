<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\File;

use JardisSupport\Migration\Exception\InvalidMigrationFile;

/** Entry names of a directory in byte order; none when the directory does not exist. */
final class ListDirectory
{
    /**
     * @return list<string>
     * @throws InvalidMigrationFile when the directory exists but cannot be read
     */
    public function __invoke(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }
        $names = @scandir($directory);
        if ($names === false) {
            throw new InvalidMigrationFile($directory, 'cannot read the directory. Check its permissions.');
        }
        $names = array_values(array_diff($names, ['.', '..']));
        sort($names, SORT_STRING);

        return $names;
    }
}
