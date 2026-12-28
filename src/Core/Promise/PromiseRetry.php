<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Promise;

use KaririCode\AsyncPrimitives\Core\Retry\BackoffRetryPolicy;
use KaririCode\AsyncPrimitives\Core\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;

/**
 * Retries with an optional time limit on each attempt, in one call: the
 * retry loop of RetryExecutor around PromiseTimeout.
 *
 * Preconditions: the time limit applies to each attempt, not to the whole
 * sequence; a TimeoutException is a DeadlineExceeded failure, which the
 * default classification retries (ADR-011, ADR-012) — pass a predicate when
 * the operation must not run twice.
 *
 * Thread-safety: stateless; see RetryConfiguration for the backoff.
 *
 * Side effects: runs the operation up to maxAttempts times, blocks between
 * attempts and arms SIGALRM per attempt when a limit is given.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Promise\PromiseRetry;
 * use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
 * use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
 *
 * $calls = 0;
 * $rate = PromiseRetry::execute(
 *     static function () use (&$calls): float {
 *         return ++$calls === 1 ? throw new \RuntimeException('busy') : 5.42;
 *     },
 *     new RetryConfiguration(new FixedBackoff(10), maxAttempts: 3),
 *     timeoutSec: 2.0,   // for each attempt
 * );
 *
 * assert($rate === 5.42 && $calls === 2);
 * ```
 *
 * References: ADR-004 (Contract Retry Policy); ADR-009 (Timeouts); ADR-003
 * (callables, not promise types); ADR-011, ADR-012.
 *
 * @see https://aws.amazon.com/blogs/architecture/exponential-backoff-and-jitter/
 *
 * @since 4.0.0
 *
 * @api
 */
final class PromiseRetry
{
    /**
     * Run an operation with retries and an optional per-attempt timeout.
     *
     * @template TResult
     *
     * @param callable(): TResult     $operation
     * @param RetryConfiguration|null $retry     backoff, attempt budget and retriable predicate
     *                                           (exponential backoff, 3 attempts when null)
     *
     * @return TResult
     */
    public static function execute(
        callable $operation,
        ?RetryConfiguration $retry = null,
        ?float $timeoutSec = null,
    ): mixed {
        $policy = new BackoffRetryPolicy($retry ?? new RetryConfiguration(new ExponentialBackoff()));

        if ($timeoutSec === null) {
            return RetryExecutor::run($operation, $policy);
        }

        return RetryExecutor::run(
            /** @return TResult */
            static fn() => PromiseTimeout::withTimeout($operation, $timeoutSec),
            $policy,
        );
    }
}
