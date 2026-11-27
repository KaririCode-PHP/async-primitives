<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Promise;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use KaririCode\AsyncPrimitives\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Retry\RetryExecutor;

/**
 * Convenience class: wraps any callable with retry + optional timeout.
 *
 * Combines RetryExecutor with PromiseTimeout in a single fluent call.
 *
 * References: ADR-004 (Contract Retry Policy).
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Promise\PromiseRetry;
 *     use KaririCode\AsyncPrimitives\Retry\FixedBackoff;
 *     use KaririCode\AsyncPrimitives\Retry\RetryConfiguration;
 *
 *     $rates = PromiseRetry::execute(
 *         static fn (): array => $client->fetchRates(),
 *         new RetryConfiguration(new FixedBackoff(200), maxAttempts: 3),
 *         timeoutSec: 2.0, // per attempt
 *     );
 *
 * @since 4.0.0
 */
final class PromiseRetry
{
    /**
     * Run an operation with retries and an optional per-attempt timeout.
     *
     * @param RetryConfiguration|null $retry backoff, attempt budget and retriable predicate
     *                                       (exponential backoff, 3 attempts when null)
     */
    public static function execute(
        callable $operation,
        ?RetryConfiguration $retry = null,
        ?float $timeoutSec = null,
    ): mixed {
        $retry ??= new RetryConfiguration(new ExponentialBackoff());

        $wrappedOperation = $timeoutSec !== null
            ? static fn(): mixed => PromiseTimeout::withTimeout($operation, $timeoutSec)
            : $operation;

        $executor = new RetryExecutor(
            backoff: $retry->backoff,
            isRetriable: $retry->shouldRetry(...),
        );

        return $executor->execute($wrappedOperation, $retry->maxAttempts);
    }
}
