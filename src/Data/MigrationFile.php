<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Data;

/** A migration file that was read and checked. Source and file name together identify it in the version table. */
final readonly class MigrationFile
{
    /**
     * @param MigrationHeader|null $header null for the headerless SQL file of a package
     * @param string $body SQL text with LF line ends
     * @param string $checksum sha256 (hex) of the body
     */
    public function __construct(
        public LocatedFile $file,
        public ?MigrationHeader $header,
        public string $body,
        public string $checksum,
    ) {
    }
}
