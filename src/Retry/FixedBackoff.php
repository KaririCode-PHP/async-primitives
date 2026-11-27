<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;

/**
 * Fixed-delay backoff: every attempt waits the same duration.
 *
 * Useful for polling or rate-limited APIs with a known cooldown.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Retry\FixedBackoff;
 *
 *     $backoff = new FixedBackoff(delayMs: 250); // every retry waits 250 ms
 *
 * @since 4.0.0
 */
final readonly class FixedBackoff implements BackoffStrategy
{
    public int $baseDelayMs;

    public int $maxDelayMs;

    public function __construct(
        private int $delayMs = 1_000,
    ) {
        $this->baseDelayMs = $delayMs;
        $this->maxDelayMs = $delayMs;
    }

    #[\Override]
    public function calculateDelay(int $attempt): int
    {
        return $this->delayMs;
    }

    #[\Override]
    public function hasJitter(): bool
    {
        return false;
    }
}
