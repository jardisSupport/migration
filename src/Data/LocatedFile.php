<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Data;

/** A migration file found on disk, not read yet. */
final readonly class LocatedFile
{
    /**
     * @param string $source `app`, or the Composer name of the package
     * @param string $path resolved absolute path
     * @param string $label path relative to the project, for messages
     * @param string|null $name `{name}` of `{NNNN}_{name}.sql`, null for the headerless SQL file of a package
     */
    public function __construct(
        public string $source,
        public string $fileName,
        public string $path,
        public string $label,
        public ?string $name,
    ) {
    }
}
