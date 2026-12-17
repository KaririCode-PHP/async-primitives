<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;

/**
 * Waits that grow by the same step with every failed attempt:
 * delay = min(maxDelay, baseDelay × attempt), for when exponential growth
 * would back off too fast.
 *
 * Preconditions: baseDelayMs ≥ 0 and maxDelayMs ≥ baseDelayMs, or the
 * constructor throws InvalidConfigurationException (1450); $attempt below 1
 * counts as 1.
 *
 * Thread-safety: immutable; share it freely.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Core\Retry\LinearBackoff;
 *
 *     $backoff = new LinearBackoff(baseDelayMs: 200, maxDelayMs: 2_000); // 200, 400, 600 ms … capped at 2 s
 *
 * References: ADR-004 (Contract Retry Policy).
 *
 * @see https://aws.amazon.com/blogs/architecture/exponential-backoff-and-jitter/
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class LinearBackoff implements BackoffStrategy
{
    public function __construct(
        public int $baseDelayMs = 100,
        public int $maxDelayMs = 10_000,
    ) {
        match (true) {
            $baseDelayMs < 0 => throw InvalidConfigurationException::invalidValue('baseDelayMs', 'must be >= 0'),
            $maxDelayMs < $baseDelayMs => throw InvalidConfigurationException::invalidValue('maxDelayMs', 'must be >= baseDelayMs'),
            default => null,
        };
    }

    #[\Override]
    public function calculateDelay(int $attempt): int
    {
        // intdiv() keeps the comparison in integers: base × attempt may not fit in one
        $attempt = max(1, $attempt);

        return $this->baseDelayMs > 0 && $attempt > intdiv($this->maxDelayMs, $this->baseDelayMs)
            ? $this->maxDelayMs
            : $this->baseDelayMs * $attempt;
    }

    #[\Override]
    public function hasJitter(): bool
    {
        return false;
    }
}
