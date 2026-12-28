<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Integration;

use KaririCode\AsyncPrimitives\Contract\MetricsCollector;
use KaririCode\AsyncPrimitives\Contract\PoolableResource;
use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsCollector;
use KaririCode\AsyncPrimitives\Core\Pool\GenericPool;
use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
use KaririCode\AsyncPrimitives\Core\Retry\BackoffRetryPolicy;
use KaririCode\AsyncPrimitives\Core\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;
use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutConfiguration;
use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutExecutor;

/**
 * One entry point for resilient I/O: retries with backoff, a time limit on
 * each attempt and metrics per operation (a success or failure counter and
 * the latency of the whole sequence), built once at bootstrap and reused.
 *
 * Preconditions: operation names are low-cardinality (they name metric
 * series). Each attempt runs under the per-call limit when one is given,
 * else under the TimeoutConfiguration passed to the constructor, else
 * without a limit.
 *
 * Thread-safety: holds immutable configuration and a shared collector; one
 * instance serves the process's fibers.
 *
 * Side effects: runs the operation with retries (blocking waits) under the
 * time limit, and records success and failure counters and latency in its
 * MetricsCollector.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
 * use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
 * use KaririCode\AsyncPrimitives\Integration\ArfaBridge;
 *
 * $bridge = new ArfaBridge(new RetryConfiguration(new FixedBackoff(10), maxAttempts: 3));
 * $calls = 0;
 *
 * $rate = $bridge->execute('rates.fetch', static function () use (&$calls): float {
 *     return ++$calls === 1 ? throw new \RuntimeException('busy') : 5.42;
 * }, timeoutSec: 2.0);
 *
 * assert($rate === 5.42 && $calls === 2);
 * assert($bridge->metrics->snapshot()->counters === ['rates.fetch.success' => 1]);
 * ```
 *
 * References: ADR-004 (Contract Retry Policy); ADR-006 (Time and
 * Randomness); ADR-009 (Timeouts).
 *
 * @see https://resilience4j.readme.io/docs/retry
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class ArfaBridge
{
    private RetryConfiguration $retry;

    private BackoffRetryPolicy $policy;

    private ?TimeoutExecutor $timeouts;

    /**
     * @param RetryConfiguration|null   $retry   backoff, attempt budget and retriable predicate
     *                                           (exponential backoff, 3 attempts when null)
     * @param TimeoutConfiguration|null $timeout limit for every attempt; null for none
     */
    public function __construct(
        ?RetryConfiguration $retry = null,
        ?TimeoutConfiguration $timeout = null,
        public MetricsCollector $metrics = new InMemoryMetricsCollector(),
    ) {
        $this->retry = $retry ?? new RetryConfiguration(new ExponentialBackoff());
        $this->policy = new BackoffRetryPolicy($this->retry);
        $this->timeouts = $timeout === null ? null : new TimeoutExecutor($timeout);
    }

    /**
     * Execute an operation with retry, timeout, and metrics.
     *
     * @template TResult
     *
     * @param string              $operationName For metrics labeling
     * @param callable(): TResult $operation
     * @param int|null            $maxAttempts   Overrides the configured budget
     * @param float|null          $timeoutSec    Per-attempt limit; null = the configured one, if any
     *
     * @return TResult
     */
    public function execute(
        string $operationName,
        callable $operation,
        ?int $maxAttempts = null,
        ?float $timeoutSec = null,
    ): mixed {
        $started = (int) hrtime(true);

        try {
            $result = RetryExecutor::run($this->attempt($operation, $timeoutSec), $this->policy($maxAttempts));
            $this->metrics->increment($operationName . '.success');

            return $result;
        } catch (\Throwable $throwable) {
            $this->metrics->increment($operationName . '.failure');

            throw $throwable;
        } finally {
            $this->metrics->recordLatency($operationName, (float) ((int) hrtime(true) - $started) / 1e6);
        }
    }

    /**
     * Build a GenericPool from a factory; the pool keeps its own statistics.
     *
     * @template TResource of PoolableResource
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

    /**
     * @template TResult
     *
     * @param callable(): TResult $operation
     *
     * @return callable(): TResult
     */
    private function attempt(callable $operation, ?float $timeoutSec): callable
    {
        $timeouts = $timeoutSec === null ? $this->timeouts : ($this->timeouts ?? new TimeoutExecutor());

        if ($timeouts === null) {
            return $operation;
        }

        return /** @return TResult */ static fn() => $timeouts->execute($operation, $timeoutSec);
    }

    private function policy(?int $maxAttempts): BackoffRetryPolicy
    {
        return $maxAttempts === null
            ? $this->policy
            : new BackoffRetryPolicy(new RetryConfiguration(backoff: $this->retry->backoff, maxAttempts: $maxAttempts, isRetriable: $this->retry->shouldRetry(...)));
    }
}
