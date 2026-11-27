<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * Backoff delay calculation strategy.
 *
 * Computes the wait time between consecutive retry attempts.
 * Supports exponential, linear, fixed, and jittered strategies.
 *
 * Exponential backoff with jitter prevents thundering herd:
 *   delay = min(maxDelay, baseDelay × 2^attempt)
 *   jitter = random(0, delay × jitterFactor)
 *   actualDelay = delay + jitter
 *
 * Preconditions: $attempt starts at 1 for the first retry; delays and bounds
 * are in milliseconds, and calculateDelay() never returns more than
 * maxDelayMs.
 *
 * Thread-safety: fixed, linear, exponential and full or equal jitter keep no
 * state and can be shared; decorrelated jitter remembers its previous delay,
 * so each retry sequence needs its own instance.
 *
 * Side effects: none: calculateDelay() only computes. Jittered
 * implementations draw random numbers, and the decorrelated mode remembers
 * its previous delay.
 *
 * References: ADR-004 (Contract Retry Policy).
 *
 * Example:
 *
 *     // Attempt 1 is the first retry; no delay exceeds $backoff->maxDelayMs
 *     usleep($backoff->calculateDelay($attempt) * 1_000);
 *
 * @since 4.0.0
 *
 * @link https://datatracker.ietf.org/doc/html/rfc6585#section-4
 */
interface BackoffStrategy
{
    /**
     * Calculate delay for a given attempt.
     *
     * @param int $attempt Attempt number (1-based)
     *
     * @return int Delay in milliseconds
     */
    public function calculateDelay(int $attempt): int;

    public function hasJitter(): bool;

    /** Upper bound of calculateDelay(), in milliseconds. */
    public int $maxDelayMs { get; }

    /** Delay of the first retry before jitter, in milliseconds. */
    public int $baseDelayMs { get; }
}
