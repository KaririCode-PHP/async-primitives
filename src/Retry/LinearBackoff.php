<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;

/**
 * Linear backoff: delay = baseDelay × attempt.
 *
 * Appropriate when constant growth is preferred over exponential.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Retry\LinearBackoff;
 *
 *     $backoff = new LinearBackoff(baseDelayMs: 200, maxDelayMs: 2_000); // 200, 400, 600 ms … capped at 2 s
 *
 * @since 4.0.0
 */
final readonly class LinearBackoff implements BackoffStrategy
{
    public function __construct(
        public int $baseDelayMs = 100,
        public int $maxDelayMs = 10_000,
    ) {}

    #[\Override]
    public function calculateDelay(int $attempt): int
    {
        return min($this->baseDelayMs * $attempt, $this->maxDelayMs);
    }

    #[\Override]
    public function hasJitter(): bool
    {
        return false;
    }
}
