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
    private const DIRECTORY = '.jardis/.migrations';

    /**
     * @param Closure(string, string, string, string): list<LocatedFile> $listMigrations
     */
    public function __construct(private readonly Closure $listMigrations)
    {
    }

    /**
     * @return list<LocatedFile>
     * @throws InvalidMigrationFile when the application supports other dialects only
     */
    public function __invoke(string $projectRoot, Dialect $dialect): array
    {
        $supported = $this->supportedDialects($projectRoot);
        $wanted = $dialect->appDirectory();
        if ($supported !== [] && !in_array($wanted, $supported, true)) {
            throw new InvalidMigrationFile(self::DIRECTORY, sprintf(
                'no migrations for %s, supported: %s. Connect a supported database or create the files for %1$s.',
                $wanted,
                implode(', ', $supported),
            ));
        }

        return ($this->listMigrations)($projectRoot, self::DIRECTORY . '/' . $wanted, $projectRoot, self::SOURCE);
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
