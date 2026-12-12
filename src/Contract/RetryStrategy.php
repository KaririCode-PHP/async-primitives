<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * Runs an operation again when it fails with a failure worth retrying,
 * until it succeeds or the attempt budget runs out, so components keep one
 * retry loop instead of each writing its own.
 *
 * Preconditions: maxAttempts counts every call, the first one included (at
 * least 1), and the waits between attempts block the caller.
 *
 * Thread-safety: implementations hold their configuration only, so one
 * instance serves concurrent callers — unless its backoff is decorrelated
 * jitter, which needs one instance per concurrent caller.
 *
 * Side effects: runs the operation up to maxAttempts times and waits between
 * attempts, blocking the caller.
 *
 * Example:
 *
 *     $rates = $retry->execute(static fn (): array => $client->fetchRates(), maxAttempts: 4);
 *
 * References: ADR-004 (Contract Retry Policy); kariricode/contract
 * Resilience\RetryPolicy.
 *
 * @see https://aws.amazon.com/blogs/architecture/exponential-backoff-and-jitter/
 *
 * @since 4.0.0
 *
 * @template TResult
 *
 * @api
 */
interface RetryStrategy
{
    /**
     * Execute an operation with automatic retry on failure.
     *
     * @param callable(): TResult $operation   Operation to execute
     * @param int                 $maxAttempts Maximum number of calls (≥1)
     *
     * @return TResult Operation result on success
     *
     * @throws \KaririCode\AsyncPrimitives\Exception\RetryFailedException
     *     When retriable failures use up the attempts; a failure that is not
     *     worth retrying propagates unchanged
     */
    public function execute(callable $operation, int $maxAttempts = 3): mixed;
}
