<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * Retry execution strategy.
 *
 * Defines how operations are retried on transient failures. Central contract
 * consumed by 7+ ecosystem components (Queue, SSE, DataFlow, gRPC,
 * Observability, WebSocket, Cache) to eliminate retry-logic duplication.
 *
 * Preconditions: maxAttempts counts every call, the first one included (at
 * least 1), and the waits between attempts block the caller.
 *
 * Thread-safety: implementations hold their configuration only, so one
 * instance serves concurrent callers — unless its backoff is decorrelated
 * jitter, which needs one instance per caller.
 *
 * Side effects: runs the operation up to maxAttempts times and waits between
 * attempts, blocking the caller.
 *
 * Example:
 *
 *     $rates = $retry->execute(static fn (): array => $client->fetchRates(), maxAttempts: 4);
 *
 * @since 4.0.0
 *
 * @template TResult
 */
interface RetryStrategy
{
    /**
     * Execute an operation with automatic retry on failure.
     *
     * @param callable(): TResult $operation   Operation to execute
     * @param int                 $maxAttempts  Maximum number of attempts (≥1)
     *
     * @return TResult Operation result on success
     *
     * @throws \KaririCode\AsyncPrimitives\Exception\RetryFailedException
     *     When all attempts are exhausted
     */
    public function execute(callable $operation, int $maxAttempts = 3): mixed;
}
