<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use Random\Randomizer;

/**
 * Exponential backoff with optional jitter.
 *
 * delay = min(maxDelay, baseDelay × multiplier^(attempt − 1)) + jitter
 *
 * Without jitter, 1 000 clients retrying at the same instant cause a
 * thundering herd. Full jitter spreads retries uniformly across the
 * delay window, reducing peak load by ~63 % (AWS Architecture Blog).
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Retry\ExponentialBackoff;
 *
 *     $backoff = new ExponentialBackoff(baseDelayMs: 100, multiplier: 2.0, maxDelayMs: 5_000);
 *     $delay = $backoff->calculateDelay(3); // 400 ms, plus jitter when jitterFactor > 0
 *
 * @since 4.0.0
 *
 * @link https://aws.amazon.com/blogs/architecture/exponential-backoff-and-jitter/
 */
final readonly class ExponentialBackoff implements BackoffStrategy
{
    public function __construct(
        public int $baseDelayMs = 100,
        private float $multiplier = 2.0,
        public int $maxDelayMs = 30_000,
        private float $jitterFactor = 0.1,
        private Randomizer $randomizer = new Randomizer(),
    ) {}

    #[\Override]
    public function calculateDelay(int $attempt): int
    {
        $delay = (int) min(
            $this->maxDelayMs,
            $this->baseDelayMs * ($this->multiplier ** ($attempt - 1)),
        );

        if ($this->jitterFactor > 0.0) {
            $jitter = (int) ($delay * $this->jitterFactor * $this->randomizer->getFloat(0.0, 1.0));
            $delay += $jitter;
        }

        return min($delay, $this->maxDelayMs);
    }

    #[\Override]
    public function hasJitter(): bool
    {
        return $this->jitterFactor > 0.0;
    }
}
