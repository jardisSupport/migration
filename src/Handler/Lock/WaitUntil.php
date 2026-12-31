<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Lock;

use Closure;

/** Repeats an attempt until it succeeds or the wait time is over. Returns whether it succeeded. */
final class WaitUntil
{
    private const PAUSE_MICROSECONDS = 100_000;

    public function __construct(private readonly int $seconds)
    {
    }

    /**
     * @param Closure(): bool $attempt
     */
    public function __invoke(Closure $attempt): bool
    {
        $deadline = hrtime(true) + $this->seconds * 1_000_000_000;
        while (!$attempt()) {
            if (hrtime(true) >= $deadline) {
                return false;
            }
            usleep(self::PAUSE_MICROSECONDS);
        }

        return true;
    }
}
