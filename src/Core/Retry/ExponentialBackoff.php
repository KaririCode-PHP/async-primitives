<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use Random\Randomizer;

/**
 * Waits that multiply with every failed attempt, up to a cap, with optional
 * proportional jitter:
 *
 *     d     = min(maxDelay, baseDelay × multiplier^(attempt − 1))
 *     delay = d − random(0, d × jitterFactor)
 *
 * Jitter takes time off the delay rather than adding it, so the cap holds
 * and clients that reached it still spread out instead of retrying in
 * lockstep.
 *
 * Preconditions: baseDelayMs ≥ 0, maxDelayMs ≥ baseDelayMs, a finite
 * multiplier ≥ 1 and jitterFactor between 0 and 1, or the constructor throws
 * InvalidConfigurationException (1450); $attempt below 1 counts as 1.
 *
 * Thread-safety: immutable; the Randomizer is the only shared state, so
 * share an instance only where its engine may be shared.
 *
 * Side effects: none; jitter draws from the injected Randomizer.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Retry\ExponentialBackoff;
 *
 * $backoff = new ExponentialBackoff(baseDelayMs: 100, maxDelayMs: 500, jitterFactor: 0.0);
 *
 * assert($backoff->calculateDelay(1) === 100);
 * assert($backoff->calculateDelay(3) === 400);
 * assert($backoff->calculateDelay(4) === 500);
 * ```
 *
 * References: ADR-004 (Contract Retry Policy); ADR-006 (Time and
 * Randomness); Brooker, "Exponential Backoff And Jitter", AWS Architecture
 * Blog (2015).
 *
 * @see https://aws.amazon.com/blogs/architecture/exponential-backoff-and-jitter/
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class ExponentialBackoff implements BackoffStrategy
{
    public function __construct(
        public int $baseDelayMs = 100,
        private float $multiplier = 2.0,
        public int $maxDelayMs = 30_000,
        private float $jitterFactor = 0.1,
        private Randomizer $randomizer = new Randomizer(),
    ) {
        match (true) {
            $baseDelayMs < 0 => throw InvalidConfigurationException::belowMinimum('baseDelayMs', 0),
            $maxDelayMs < $baseDelayMs => throw InvalidConfigurationException::belowOther('maxDelayMs', 'baseDelayMs'),
            !is_finite($multiplier) || $multiplier < 1.0 => throw InvalidConfigurationException::notFiniteOrBelow('multiplier', 1.0),
            !($jitterFactor >= 0.0 && $jitterFactor <= 1.0) => throw InvalidConfigurationException::outsideRange(field: 'jitterFactor', minimum: 0.0, maximum: 1.0),
            default => null,
        };
    }

    #[\Override]
    public function calculateDelay(int $attempt): int
    {
        $growth = $this->multiplier ** (float) (max(1, $attempt) - 1);
        $delay = (int) min((float) $this->maxDelayMs, (float) $this->baseDelayMs * $growth);

        if ($this->jitterFactor > 0.0) {
            $delay -= (int) ((float) $delay * $this->jitterFactor * $this->randomizer->getFloat(0.0, 1.0));
        }

        return $delay;
    }

    #[\Override]
    public function hasJitter(): bool
    {
        return $this->jitterFactor > 0.0;
    }
}
