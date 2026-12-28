<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;

/**
 * The same wait before every retry, for polling or for an API with a known
 * cooldown.
 *
 * Preconditions: delayMs ≥ 0, or the constructor throws
 * InvalidConfigurationException (1450); the attempt number is ignored.
 *
 * Thread-safety: immutable; share it freely.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
 *
 * $backoff = new FixedBackoff(delayMs: 250);
 *
 * assert($backoff->calculateDelay(1) === 250 && $backoff->calculateDelay(9) === 250);
 * assert(!$backoff->hasJitter());
 * ```
 *
 * References: ADR-004 (Contract Retry Policy).
 *
 * @see https://aws.amazon.com/blogs/architecture/exponential-backoff-and-jitter/
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class FixedBackoff implements BackoffStrategy
{
    public int $baseDelayMs;

    public int $maxDelayMs;

    public function __construct(
        private int $delayMs = 1_000,
    ) {
        if ($delayMs < 0) {
            throw InvalidConfigurationException::belowMinimum('delayMs', 0);
        }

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
