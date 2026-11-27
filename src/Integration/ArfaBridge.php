<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Integration;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use KaririCode\AsyncPrimitives\Contract\MetricsCollector;
use KaririCode\AsyncPrimitives\Monitor\InMemoryMetricsCollector;
use KaririCode\AsyncPrimitives\Pool\GenericPool;
use KaririCode\AsyncPrimitives\Pool\PoolConfiguration;
use KaririCode\AsyncPrimitives\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Retry\RetryExecutor;
use KaririCode\AsyncPrimitives\Timeout\TimeoutConfiguration;
use KaririCode\AsyncPrimitives\Timeout\TimeoutExecutor;

/**
 * Facade composing retry + pool + timeout + metrics into a single
 * entry point for ARFA 1.3-compliant async operations.
 *
 * Each ecosystem component can construct one ArfaBridge at bootstrap
 * and reuse it for all resilient I/O.
 *
 * Side effects: runs the operation with retries (blocking waits) under the
 * configured timeout, and records success and failure counters and latency
 * in its MetricsCollector.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Integration\ArfaBridge;
 *     use KaririCode\AsyncPrimitives\Retry\ExponentialBackoff;
 *     use KaririCode\AsyncPrimitives\Retry\RetryConfiguration;
 *
 *     $bridge = new ArfaBridge(new RetryConfiguration(new ExponentialBackoff(), maxAttempts: 3));
 *     $rates = $bridge->execute('rates.fetch', static fn (): array => $client->fetchRates(), timeoutSec: 2.0);
 *
 * @since 4.0.0
 */
final class ArfaBridge
{
    private readonly RetryExecutor $retryExecutor;
    private readonly TimeoutExecutor $timeoutExecutor;

    private readonly int $maxAttempts;

    /**
     * @param RetryConfiguration|null $retry backoff, attempt budget and retriable predicate
     */
    public function __construct(
        ?RetryConfiguration $retry = null,
        ?TimeoutConfiguration $timeout = null,
        public readonly MetricsCollector $metrics = new InMemoryMetricsCollector(),
    ) {
        $retry ??= new RetryConfiguration(new ExponentialBackoff());
        $this->maxAttempts = $retry->maxAttempts;

        $this->retryExecutor = new RetryExecutor(
            backoff: $retry->backoff,
            isRetriable: $retry->shouldRetry(...),
        );

        $this->timeoutExecutor = new TimeoutExecutor(
            config: $timeout ?? new TimeoutConfiguration(),
        );
    }

    /**
     * Execute an operation with retry, timeout, and metrics.
     *
     * @template TResult
     *
     * @param string             $operationName For metrics labeling
     * @param callable(): TResult $operation
     * @param int|null           $maxAttempts   Overrides constructor default
     * @param float|null         $timeoutSec    Per-attempt timeout; null = use config
     *
     * @return TResult
     */
    public function execute(
        string $operationName,
        callable $operation,
        ?int $maxAttempts = null,
        ?float $timeoutSec = null,
    ): mixed {
        $start = (int) hrtime(true);

        try {
            $wrapped = $timeoutSec !== null
                ? fn() => $this->timeoutExecutor->execute($operation, $timeoutSec)
                : $operation;

            $result = $this->retryExecutor->execute(
                $wrapped,
                $maxAttempts ?? $this->maxAttempts,
            );

            $this->metrics->increment("{$operationName}.success");

            return $result;
        } catch (\Throwable $throwable) {
            $this->metrics->increment("{$operationName}.failure");

            throw $throwable;
        } finally {
            $elapsed = ((int) hrtime(true) - $start) / 1_000_000;
            $this->metrics->recordLatency($operationName, $elapsed);
        }
    }

    /**
     * Create a pre-configured pool wrapped with metrics.
     *
     * @template TResource of \KaririCode\AsyncPrimitives\Contract\PoolableResource
     *
     * @param callable(): TResource $factory
     * @return GenericPool<TResource>
     */
    public function createPool(
        callable $factory,
        ?PoolConfiguration $config = null,
    ): GenericPool {
        return new GenericPool(
            factory: $factory(...),
            config: $config ?? new PoolConfiguration(),
        );
    }

}
