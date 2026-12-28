<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * The wait before a retry as a function of the attempt number: fixed,
 * linear, exponential or jittered growth, never above $maxDelayMs.
 *
 * The exponential strategies grow as baseDelay × multiplier^(attempt − 1)
 * up to the cap; jitter spreads the waits of clients that failed together,
 * so they do not retry in lockstep (Brooker 2015).
 *
 * Preconditions: $attempt is the number of calls already made, all of them
 * failed (1 before the first retry), as kariricode/contract's RetryPolicy
 * counts it; a value below 1 is treated as 1. Delays and bounds are whole
 * milliseconds, and calculateDelay() returns 0 to $maxDelayMs.
 *
 * Thread-safety: fixed, linear, exponential and full or equal jitter keep no
 * state and can be shared; decorrelated jitter remembers its previous delay
 * within a retry sequence, so concurrent sequences need their own instance.
 *
 * Side effects: none: calculateDelay() only computes. Jittered
 * implementations draw random numbers, and the decorrelated mode remembers
 * its previous delay.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
 * use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
 * use KaririCode\AsyncPrimitives\Core\Retry\LinearBackoff;
 *
 * $waits = static fn (BackoffStrategy $backoff): array => array_map(
 *     $backoff->calculateDelay(...),
 *     [1, 2, 3, 4],
 * );
 *
 * assert($waits(new LinearBackoff(baseDelayMs: 100, maxDelayMs: 300)) === [100, 200, 300, 300]);
 * assert($waits(new FixedBackoff(250)) === [250, 250, 250, 250]);
 * ```
 *
 * References: ADR-004 (Contract Retry Policy); Brooker, "Exponential
 * Backoff And Jitter", AWS Architecture Blog (2015).
 *
 * @see https://aws.amazon.com/blogs/architecture/exponential-backoff-and-jitter/
 *
 * @since 4.0.0
 *
 * @api
 */
interface BackoffStrategy
{
    /**
     * The wait before the next call, in milliseconds.
     *
     * @param int $attempt Calls already made, all failed (1-based)
     */
    public function calculateDelay(int $attempt): int;

    public function hasJitter(): bool;

    /** Upper bound of calculateDelay(), in milliseconds. */
    public int $maxDelayMs { get; }

    /** Delay of the first retry before jitter, in milliseconds. */
    public int $baseDelayMs { get; }
}
