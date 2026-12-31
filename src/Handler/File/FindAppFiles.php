<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\File;

use Closure;
use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Data\LocatedFile;
use JardisSupport\Migration\Exception\InvalidMigrationFile;

/** Migration files of the application for one dialect; none when the application has no migrations at all. */
final class FindAppFiles
{
    public const SOURCE = 'app';
    public const INITIAL_SCHEMA = '0001_schema.sql';
    private const DIRECTORY = '.jardis/.migrations';

    /**
     * @param Closure(string, string, string, string): list<LocatedFile> $listMigrations
     * @param Closure(string, string, list<string>): void $checkDirectories
     */
    public function __construct(
        private readonly Closure $listMigrations,
        private readonly Closure $checkDirectories,
    ) {
    }

    /**
     * @return list<LocatedFile>
     * @throws InvalidMigrationFile when a directory is no dialect, the application supports other
     *         dialects only, or the initial schema is missing
     */
    public function __invoke(string $projectRoot, Dialect $dialect): array
    {
        ($this->checkDirectories)($projectRoot, self::DIRECTORY, array_map(
            static fn (Dialect $supported): string => $supported->appDirectory(),
            Dialect::cases(),
        ));
        $supported = $this->supportedDialects($projectRoot);
        $wanted = $dialect->appDirectory();
        if ($supported !== [] && !in_array($wanted, $supported, true)) {
            throw new InvalidMigrationFile(self::DIRECTORY, sprintf(
                'no migrations for %s, supported: %s. Connect a supported database or create the files for %1$s.',
                $wanted,
                implode(', ', $supported),
            ));
        }

        $directory = self::DIRECTORY . '/' . $wanted;
        $files = ($this->listMigrations)($projectRoot, $directory, $projectRoot, self::SOURCE);
        if ($supported !== [] && !in_array(self::INITIAL_SCHEMA, array_column($files, 'fileName'), true)) {
            throw new InvalidMigrationFile($directory, sprintf(
                '%s is missing. Restore it, every database starts from it.',
                self::INITIAL_SCHEMA,
            ));
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    private function supportedDialects(string $projectRoot): array
    {
        $supported = [];
        foreach (Dialect::cases() as $dialect) {
            if (is_dir($projectRoot . '/' . self::DIRECTORY . '/' . $dialect->appDirectory())) {
                $supported[] = $dialect->appDirectory();
            }
        }

        return $supported;
    }
}
