<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use Random\Randomizer;

/**
 * Randomised waits, so clients that failed together retry at different
 * times. With cap = min(maxDelay, baseDelay × 2^(attempt − 1)):
 *
 *     Full:          random(0, cap)
 *     Equal:         cap/2 + random(0, cap/2)
 *     Decorrelated:  min(maxDelay, random(baseDelay, previous × 3))
 *
 * Every delay is then held between 1 ms and maxDelayMs.
 *
 * Preconditions: baseDelayMs ≥ 0 and maxDelayMs ≥ baseDelayMs, or the
 * constructor throws InvalidConfigurationException (1450). $attempt below 1
 * counts as 1. In Decorrelated mode a delay depends on the previous one, so
 * calls come in attempt order; attempt 1 starts a new sequence from
 * baseDelayMs.
 *
 * Thread-safety: Full and Equal modes keep no state; Decorrelated remembers
 * the previous delay, so concurrent retry sequences need their own instance.
 *
 * Side effects: draws from the injected Randomizer; Decorrelated mode
 * records the delay it returned.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Retry\JitteredBackoff;
 * use KaririCode\AsyncPrimitives\Core\Retry\JitterMode;
 *
 * $backoff = new JitteredBackoff(baseDelayMs: 100, maxDelayMs: 500, mode: JitterMode::Full);
 * $wait = $backoff->calculateDelay(4);   // a random wait under min(500, 800)
 *
 * assert($wait >= 1 && $wait <= 500);
 * assert($backoff->hasJitter());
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
final class JitteredBackoff implements BackoffStrategy
{
    private int $previousDelay;

    public function __construct(
        public readonly int $baseDelayMs = 100,
        public readonly int $maxDelayMs = 30_000,
        private readonly JitterMode $mode = JitterMode::Full,
        private readonly Randomizer $randomizer = new Randomizer(),
    ) {
        match (true) {
            $baseDelayMs < 0 => throw InvalidConfigurationException::belowMinimum('baseDelayMs', 0),
            $maxDelayMs < $baseDelayMs => throw InvalidConfigurationException::belowOther('maxDelayMs', 'baseDelayMs'),
            default => null,
        };

        $this->previousDelay = $baseDelayMs;
    }

    #[\Override]
    public function calculateDelay(int $attempt): int
    {
        $attempt = max(1, $attempt);
        $delay = match ($this->mode) {
            JitterMode::Full => $this->randomizer->getInt(0, $this->cap($attempt)),
            JitterMode::Equal => $this->equalJitter($this->cap($attempt)),
            JitterMode::Decorrelated => $this->decorrelatedJitter($attempt),
        };

        $this->previousDelay = $delay;

        return min(max(1, $delay), $this->maxDelayMs);
    }

    #[\Override]
    public function hasJitter(): bool
    {
        return true;
    }

    /** min(maxDelay, baseDelay × 2^(attempt − 1)), computed in floats so it cannot overflow. */
    private function cap(int $attempt): int
    {
        return (int) min((float) $this->maxDelayMs, (float) $this->baseDelayMs * 2.0 ** (float) ($attempt - 1));
    }

    private function equalJitter(int $cap): int
    {
        $half = intdiv($cap, 2);

        return $half + $this->randomizer->getInt(0, $cap - $half);
    }

    private function decorrelatedJitter(int $attempt): int
    {
        $previous = $attempt === 1 ? $this->baseDelayMs : $this->previousDelay;

        return min($this->maxDelayMs, $this->randomizer->getInt($this->baseDelayMs, max($this->baseDelayMs, $previous * 3)));
    }
}
