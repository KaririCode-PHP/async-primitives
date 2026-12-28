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
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsSnapshot;
 *
 * $snapshot = new InMemoryMetricsSnapshot(
 *     latencies: ['checkout' => 182.0],
 *     counters: ['orders.placed' => 7],
 *     gauges: ['queue.depth' => 3],
 *     capturedAt: new DateTimeImmutable('2026-03-05 12:00:00 UTC'),
 * );
 *
 * assert($snapshot->latencies['checkout'] === 182.0);
 * assert($snapshot->capturedAt->format('H:i') === '12:00');
 * ```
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
