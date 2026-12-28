<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Monitor;

use KaririCode\AsyncPrimitives\Contract\MetricsCollector;
use KaririCode\AsyncPrimitives\Contract\MetricsSnapshot;
use KaririCode\AsyncPrimitives\Core\Clock\SystemClock;
use Psr\Clock\ClockInterface;

/**
 * Keeps latency observations, counters and gauges in process memory, so a
 * worker can report its own throughput and latency percentiles without an
 * external metrics backend — or hold them until an exporter reads a
 * snapshot.
 *
 * Preconditions: latencies are in milliseconds; memory grows with the number
 * of distinct metric and operation names, so keep them low-cardinality;
 * tracker() returns null for an operation never recorded. A snapshot carries
 * the p95 of each operation's latency window.
 *
 * Thread-safety: the state of one process, shared among its fibers; other
 * processes do not see it — export snapshots for that.
 *
 * Side effects: recordLatency(), increment(), gauge() and reset() change the
 * store; snapshot() reads the clock.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsCollector;
 *
 * $metrics = new InMemoryMetricsCollector();
 * foreach ([12.5, 8.0, 40.0] as $duration) {
 *     $metrics->recordLatency('db.query', $duration);
 * }
 * $metrics->gauge('db.connections', 4);
 *
 * assert($metrics->tracker('db.query')?->p95() === 40.0);
 * assert($metrics->snapshot()->gauges === ['db.connections' => 4]);
 * assert($metrics->tracker('cache.get') === null);
 * ```
 *
 * References: ADR-006 (Time and Randomness); Prometheus, "Metric and label
 * naming".
 *
 * @see https://prometheus.io/docs/practices/naming/
 *
 * @since 4.0.0
 *
 * @api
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
        ($this->latencyTrackers[$operation] ??= new LatencyTracker())->record($durationMs);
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
        return new InMemoryMetricsSnapshot(
            latencies: array_map(static fn(LatencyTracker $tracker): float => $tracker->p95(), $this->latencyTrackers),
            counters: $this->counters,
            gauges: $this->gauges,
            capturedAt: $this->clock->now(),
        );
    }

    /**
     * The latency window of one operation, for percentiles beyond the p95 of
     * a snapshot.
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
