<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\File;

use JardisSupport\Migration\Data\LocatedFile;
use JardisSupport\Migration\Data\MigrationHeader;
use JardisSupport\Migration\Data\SchemaState;
use JardisSupport\Migration\Exception\InvalidMigrationFile;

/** Parses the header lines `-- key: value` above the first blank line. */
final class ParseHeader
{
    private const FORMAT_VERSION = 1;
    private const INITIAL_SCHEMA = '0001_schema.sql';
    private const TABLE_LINE = '/^-- table: ([^\s(),"`]+) \(([^\s(),"`]+(?:, [^\s(),"`]+)*)\)$/D';

    /**
     * @throws InvalidMigrationFile
     */
    public function __invoke(LocatedFile $file, string $header): MigrationHeader
    {
        $lines = explode("\n", $header);
        $this->checkVersion($file, array_shift($lines));
        if ($file->source !== FindAppFiles::SOURCE || $file->fileName !== self::INITIAL_SCHEMA) {
            if ($lines !== []) {
                throw $this->invalid($file, sprintf(
                    'unexpected header line "%s". This file takes only the version line, then a blank line.',
                    $lines[0],
                ));
            }

            return new MigrationHeader(self::FORMAT_VERSION);
        }

        return $this->schemaHeader($file, $lines);
    }

    private function checkVersion(LocatedFile $file, string $line): void
    {
        if (preg_match('/^-- jardis-migration: (\d+)$/D', $line, $match) !== 1) {
            throw $this->invalid($file, 'line 1 must be "-- jardis-migration: 1". Add it.');
        }
        if ($match[1] !== (string) self::FORMAT_VERSION) {
            throw $this->invalid($file, sprintf(
                'unknown format version %s, supported: %d. Update jardissupport/migration.',
                $match[1],
                self::FORMAT_VERSION,
            ));
        }
    }

    /**
     * @param list<string> $lines
     */
    private function schemaHeader(LocatedFile $file, array $lines): MigrationHeader
    {
        $state = null;
        $tables = [];
        foreach ($lines as $line) {
            if ($state === null && preg_match('/^-- state: (draft|fixed)$/D', $line, $match) === 1) {
                $state = SchemaState::from($match[1]);
                continue;
            }
            $isTable = preg_match(self::TABLE_LINE, $line, $match) === 1;
            if (!$isTable || isset($tables[$match[1]])) {
                throw $this->invalid($file, sprintf(
                    'invalid header line "%s". Allowed are "-- state: draft|fixed" once and "-- table: name (column, '
                    . 'column)" once per table, names unquoted.',
                    $line,
                ));
            }
            $tables[$match[1]] = explode(', ', $match[2]);
        }
        if ($state === null) {
            throw $this->invalid($file, 'no state in the header. Add "-- state: draft" or "-- state: fixed".');
        }

        return new MigrationHeader(self::FORMAT_VERSION, $state, $tables);
    }

    private function invalid(LocatedFile $file, string $problem): InvalidMigrationFile
    {
        return new InvalidMigrationFile($file->label, $problem);
    }
}
