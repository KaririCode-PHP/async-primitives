<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Retry;

/**
 * How JitteredBackoff spreads a wait, after the three schemes Brooker
 * compared for clients that fail together. Not a wire value, so the enum is
 * not backed.
 *
 * Preconditions: none.
 *
 * Thread-safety: enum cases are immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Retry\JitteredBackoff;
 * use KaririCode\AsyncPrimitives\Core\Retry\JitterMode;
 *
 * // Equal keeps at least half of the exponential wait, here 800 ms on the fourth attempt
 * $backoff = new JitteredBackoff(baseDelayMs: 100, mode: JitterMode::Equal);
 * $wait = $backoff->calculateDelay(4);
 *
 * assert($wait >= 400 && $wait <= 800);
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
enum JitterMode
{
    /** random(0, cap): the widest spread; a wait can be 0. */
    case Full;

    /** cap/2 + random(0, cap/2): never less than half the cap. */
    case Equal;

    /** random(base, previous × 3), capped: grows from the last wait instead of the attempt number. */
    case Decorrelated;
}
