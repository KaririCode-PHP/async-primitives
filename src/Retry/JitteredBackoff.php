<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use Random\Randomizer;

/**
 * Backoff with configurable jitter strategy.
 *
 * Supports three jitter modes (per AWS Architecture Blog):
 *
 *   Full:         delay = random(0, min(maxDelay, baseDelay × 2^attempt))
 *   Equal:        half  = delay / 2; delay = half + random(0, half)
 *   Decorrelated: delay = random(baseDelay, previousDelay × 3)
 *
 * Decorrelated jitter provides the best thundering-herd mitigation
 * in benchmarks, but full jitter gives the most uniform distribution.
 *
 * Preconditions: delays are in milliseconds and $attempt starts at 1; in
 * Decorrelated mode a delay depends on the previous call, so calls must come
 * in attempt order.
 *
 * Thread-safety: Full and Equal modes keep no state; Decorrelated remembers
 * the previous delay, so give each retry sequence its own instance.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Retry\JitteredBackoff;
 *     use KaririCode\AsyncPrimitives\Retry\JitterMode;
 *
 *     // Full jitter keeps synchronized clients from retrying together (Brooker 2015)
 *     $backoff = new JitteredBackoff(baseDelayMs: 100, maxDelayMs: 30_000, mode: JitterMode::Full);
 *
 * @since 4.0.0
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
        $this->previousDelay = $this->baseDelayMs;
    }

    #[\Override]
    public function calculateDelay(int $attempt): int
    {
        $delay = match ($this->mode) {
            JitterMode::Full => $this->fullJitter($attempt),
            JitterMode::Equal => $this->equalJitter($attempt),
            JitterMode::Decorrelated => $this->decorrelatedJitter(),
        };

        $delay = min($delay, $this->maxDelayMs);
        $this->previousDelay = $delay;

        return max(1, $delay);
    }

    #[\Override]
    public function hasJitter(): bool
    {
        return true;
    }

    // ── Jitter Algorithms ────────────────────────────────────────────────

    private function fullJitter(int $attempt): int
    {
        $cap = (int) min($this->maxDelayMs, $this->baseDelayMs * (2 ** ($attempt - 1)));

        return $this->randomizer->getInt(0, $cap);
    }

    private function equalJitter(int $attempt): int
    {
        $cap = (int) min($this->maxDelayMs, $this->baseDelayMs * (2 ** ($attempt - 1)));
        $half = (int) ($cap / 2);

        return $half + $this->randomizer->getInt(0, max(1, $half));
    }

    private function decorrelatedJitter(): int
    {
        return $this->randomizer->getInt($this->baseDelayMs, min($this->maxDelayMs, $this->previousDelay * 3));
    }
}
