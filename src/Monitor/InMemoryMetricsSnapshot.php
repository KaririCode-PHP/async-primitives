<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Monitor;

use KaririCode\AsyncPrimitives\Contract\MetricsSnapshot;

/**
 * Immutable in-memory metrics snapshot.
 *
 * References: ADR-002 (readonly vs final class + private(set)).
 *
 * Example:
 *
 *     $snapshot = $metrics->snapshot(); // frozen at $snapshot->capturedAt
 *     $exporter->export($snapshot->counters, $snapshot->gauges, $snapshot->latencies);
 *
 * @since 4.0.0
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
