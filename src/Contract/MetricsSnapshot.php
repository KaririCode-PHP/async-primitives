<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * The metrics of a collector frozen at one instant, for an exporter or a
 * health endpoint to read without racing further updates.
 *
 * Preconditions: $latencies holds one p95 per operation, in milliseconds,
 * over the observations the collector still keeps; $capturedAt comes from
 * the collector's PSR-20 clock.
 *
 * Thread-safety: immutable once captured.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsCollector;
 *
 * $metrics = new InMemoryMetricsCollector();
 * $metrics->increment('orders.placed');
 * $snapshot = $metrics->snapshot();
 * $metrics->increment('orders.placed');
 *
 * // what an exporter reads does not move under it
 * assert($snapshot->counters === ['orders.placed' => 1]);
 * assert($metrics->snapshot()->counters === ['orders.placed' => 2]);
 * ```
 *
 * References: ADR-006 (Time and Randomness); OpenTelemetry metrics data
 * model.
 *
 * @see https://opentelemetry.io/docs/specs/otel/metrics/data-model/
 *
 * @since 4.0.0
 *
 * @api
 */
interface MetricsSnapshot
{
    /** @var array<string, float> p95 latency in milliseconds, keyed by operation name */
    public array $latencies { get; }

    /** @var array<string, int> All counter values keyed by metric name */
    public array $counters { get; }

    /** @var array<string, int|float> All gauge values keyed by metric name */
    public array $gauges { get; }

    public \DateTimeImmutable $capturedAt { get; }
}
