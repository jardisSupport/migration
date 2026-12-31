<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\File;

use Closure;
use JardisSupport\Migration\Data\LocatedFile;
use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Data\MigrationHeader;
use JardisSupport\Migration\Exception\InvalidMigrationFile;

/** Reads a located file, separates header and body, and computes the checksum of the body. */
final class ReadMigration
{
    /**
     * @param Closure(LocatedFile, string): MigrationHeader $parseHeader
     */
    public function __construct(private readonly Closure $parseHeader)
    {
    }

    /**
     * @throws InvalidMigrationFile
     */
    public function __invoke(LocatedFile $file): MigrationFile
    {
        $content = @file_get_contents($file->path);
        if ($content === false) {
            throw new InvalidMigrationFile($file->label, 'cannot read the file. Check its permissions.');
        }
        $content = str_replace("\r\n", "\n", $content);
        if ($file->name === null) {
            return new MigrationFile($file, null, $content, hash('sha256', $this->withoutCommentLines($content)));
        }
        if (preg_match('//u', $content) !== 1) {
            throw new InvalidMigrationFile($file->label, 'not valid UTF-8. Save the file as UTF-8.');
        }

        $parts = explode("\n\n", $content, 2);
        if (!isset($parts[1])) {
            throw new InvalidMigrationFile($file->label, 'no blank line after the header. Add one before the SQL.');
        }
        $header = ($this->parseHeader)($file, $parts[0]);

        return new MigrationFile($file, $header, $parts[1], hash('sha256', $parts[1]));
    }

    /**
     * A package may reword the comments of its first migration in a release without stopping every existing database.
     * Works on lines, so the checksum never depends on how statements are split.
     */
    private function withoutCommentLines(string $sql): string
    {
        $lines = array_map(trim(...), explode("\n", $sql));

        return implode("\n", array_filter(
            $lines,
            static fn (string $line): bool => $line !== '' && !str_starts_with($line, '--'),
        ));
    }
}
