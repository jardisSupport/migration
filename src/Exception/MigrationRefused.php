<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Exception;

use RuntimeException;

/** The run stopped before it executed a statement; the message names the reason and the way out. */
final class MigrationRefused extends RuntimeException
{
}
