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
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
 * use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;
 *
 * $retry = new RetryExecutor(new FixedBackoff(10));
 * $calls = 0;
 *
 * $rate = $retry->execute(static function () use (&$calls): float {
 *     if (++$calls < 3) {
 *         throw new \RuntimeException('rate service busy');
 *     }
 *
 *     return 5.42;
 * }, maxAttempts: 4);
 *
 * assert($rate === 5.42 && $calls === 3);
 * ```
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
     *     When retriable failures use up two attempts or more; a failure that
     *     is not worth retrying, and any failure when $maxAttempts is 1,
     *     propagates unchanged
     */
    public function execute(callable $operation, int $maxAttempts = 3): mixed;
}
