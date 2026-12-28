<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * Receives latencies, counters and gauges from async operations, so they
 * can be read in process or exported to a metrics backend.
 *
 * ARFA 1.3 P5 (Continuous Observability).
 *
 * Preconditions: $durationMs is in milliseconds. Keep metric and operation
 * names low-cardinality — never one per job or user — because collectors
 * keep a series per distinct name.
 *
 * Thread-safety: implementations keep the state of one process; share a
 * collector among that process's fibers.
 *
 * Side effects: recordLatency(), increment() and gauge() write to the
 * collector's store; snapshot() only reads it.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Contract\MetricsCollector;
 * use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsCollector;
 *
 * $charge = static function (MetricsCollector $metrics, int $cents): void {
 *     $started = hrtime(true);
 *     // the call to the payment provider goes here
 *     $metrics->recordLatency('payments.charge', (hrtime(true) - $started) / 1e6);
 *     $metrics->increment('payments.charged_cents', $cents);
 * };
 *
 * $metrics = new InMemoryMetricsCollector();
 * $charge($metrics, 990);
 * $charge($metrics, 1500);
 *
 * assert($metrics->snapshot()->counters['payments.charged_cents'] === 2490);
 * ```
 *
 * References: Prometheus, "Metric and label naming"; OpenTelemetry metrics
 * API.
 *
 * @see https://prometheus.io/docs/practices/naming/
 *
 * @since 4.0.0
 *
 * @api
 */
interface MetricsCollector
{
    /**
     * Record a latency observation.
     *
     * @param string $operation  Logical operation name
     * @param float  $durationMs Duration in milliseconds
     */
    public function recordLatency(string $operation, float $durationMs): void;

    /**
     * Increment a counter.
     *
     * @param string $metric Metric name (e.g., "retry.attempt", "pool.acquire")
     * @param int    $delta  Increment value
     */
    public function increment(string $metric, int $delta = 1): void;

    /**
     * Set a gauge value.
     *
     * @param string    $metric Metric name (e.g., "pool.size")
     * @param int|float $value  Current value
     */
    public function gauge(string $metric, int|float $value): void;

    /**
     * Capture a point-in-time snapshot of all collected metrics.
     */
    public function snapshot(): MetricsSnapshot;
}
