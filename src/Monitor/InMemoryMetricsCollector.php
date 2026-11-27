<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Monitor;

use KaririCode\AsyncPrimitives\Clock\SystemClock;
use KaririCode\AsyncPrimitives\Contract\MetricsCollector;
use KaririCode\AsyncPrimitives\Contract\MetricsSnapshot;
use Psr\Clock\ClockInterface;

/**
 * Keeps latency observations, counters and gauges in process memory, so a
 * worker can report its own throughput and latency percentiles without an
 * external metrics backend.
 * Suitable for short-lived requests (PHP-FPM) or as a staging
 * buffer before export to Prometheus/OTLP.
 *
 * ARFA 1.3 P5 (Continuous Observability): every async-primitives
 * operation reports through this collector.
 *
 * Preconditions: latencies are in milliseconds; memory grows with the number
 * of distinct metric and operation names, so keep them low-cardinality;
 * tracker() returns null for an operation never recorded.
 *
 * Thread-safety: the state of one process, shared among its fibers; other
 * processes do not see it — export snapshots for that.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Monitor\InMemoryMetricsCollector;
 *
 *     $metrics = new InMemoryMetricsCollector();
 *     $metrics->recordLatency('db.query', 12.5);
 *     $p95 = $metrics->tracker('db.query')?->p95(); // null until the operation is recorded
 *
 * @since 4.0.0
 */
final class InMemoryMetricsCollector implements MetricsCollector
{
    public function __construct(
        private readonly ClockInterface $clock = new SystemClock(),
    ) {}

    /** @var array<string, LatencyTracker> */
    private array $latencyTrackers = [];

    /** @var array<string, int> */
    private array $counters = [];

    /** @var array<string, int|float> */
    private array $gauges = [];

    #[\Override]
    public function recordLatency(string $operation, float $durationMs): void
    {
        if (!isset($this->latencyTrackers[$operation])) {
            $this->latencyTrackers[$operation] = new LatencyTracker();
        }

        $this->latencyTrackers[$operation]->record($durationMs);
    }

    #[\Override]
    public function increment(string $metric, int $delta = 1): void
    {
        $this->counters[$metric] = ($this->counters[$metric] ?? 0) + $delta;
    }

    #[\Override]
    public function gauge(string $metric, int|float $value): void
    {
        $this->gauges[$metric] = $value;
    }

    #[\Override]
    public function snapshot(): MetricsSnapshot
    {
        $latencies = [];
        foreach ($this->latencyTrackers as $operation => $tracker) {
            $latencies[$operation] = $tracker->p95();
        }

        return new InMemoryMetricsSnapshot(
            latencies: $latencies,
            counters: $this->counters,
            gauges: $this->gauges,
            capturedAt: $this->clock->now(),
        );
    }

    /**
     * Get a specific latency tracker for detailed percentile queries.
     */
    public function tracker(string $operation): ?LatencyTracker
    {
        return $this->latencyTrackers[$operation] ?? null;
    }

    public function reset(): void
    {
        $this->latencyTrackers = [];
        $this->counters = [];
        $this->gauges = [];
    }
}
