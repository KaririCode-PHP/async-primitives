<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Monitor;

use KaririCode\AsyncPrimitives\Contract\MetricsSnapshot;

/**
 * The MetricsSnapshot of InMemoryMetricsCollector: copies of its counters,
 * gauges and p95 latencies, taken at $capturedAt.
 *
 * Preconditions: built by InMemoryMetricsCollector::snapshot(); latencies
 * are p95 values in milliseconds.
 *
 * Thread-safety: immutable; share it freely.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $snapshot = $metrics->snapshot(); // frozen at $snapshot->capturedAt
 *     $exporter->export($snapshot->counters, $snapshot->gauges, $snapshot->latencies);
 *
 * References: ADR-002 (readonly vs final class + private(set)).
 *
 * @see https://opentelemetry.io/docs/specs/otel/metrics/data-model/
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class InMemoryMetricsSnapshot implements MetricsSnapshot
{
    /**
     * @param array<string, float>     $latencies
     * @param array<string, int>       $counters
     * @param array<string, int|float> $gauges
     */
    public function __construct(
        public array $latencies,
        public array $counters,
        public array $gauges,
        public \DateTimeImmutable $capturedAt,
    ) {}
}
