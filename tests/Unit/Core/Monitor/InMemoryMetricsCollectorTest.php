<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Monitor;

use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsCollector;
use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsSnapshot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryMetricsCollector::class)]
#[CoversClass(InMemoryMetricsSnapshot::class)]
final class InMemoryMetricsCollectorTest extends TestCase
{
    public function testRecordLatencyCreatesTracker(): void
    {
        $collector = new InMemoryMetricsCollector();
        $collector->recordLatency('db.query', 12.5);
        $collector->recordLatency('db.query', 15.0);

        $tracker = $collector->tracker('db.query');
        self::assertNotNull($tracker);
        self::assertSame(2, $tracker->count());
    }

    public function testIncrementAccumulatesCounters(): void
    {
        $collector = new InMemoryMetricsCollector();
        $collector->increment('retry.attempt');
        $collector->increment('retry.attempt', 3);

        $snapshot = $collector->snapshot();
        self::assertSame(4, $snapshot->counters['retry.attempt']);
    }

    public function testGaugeSetsCurrentValue(): void
    {
        $collector = new InMemoryMetricsCollector();
        $collector->gauge('pool.size', 5);
        $collector->gauge('pool.size', 8);

        $snapshot = $collector->snapshot();
        self::assertSame(8, $snapshot->gauges['pool.size']);
    }

    public function testSnapshotCapturesTimestamp(): void
    {
        $collector = new InMemoryMetricsCollector();
        $snapshot = $collector->snapshot();

        self::assertInstanceOf(\DateTimeImmutable::class, $snapshot->capturedAt);
    }

    public function testSnapshotContainsP95Latencies(): void
    {
        $collector = new InMemoryMetricsCollector();

        for ($i = 1; $i <= 100; ++$i) {
            $collector->recordLatency('api.call', (float) $i);
        }

        $snapshot = $collector->snapshot();
        self::assertArrayHasKey('api.call', $snapshot->latencies);
        self::assertSame(95.0, $snapshot->latencies['api.call']);
    }

    public function testResetClearsAll(): void
    {
        $collector = new InMemoryMetricsCollector();
        $collector->increment('counter', 10);
        $collector->gauge('gauge', 5);
        $collector->recordLatency('op', 100.0);
        $collector->reset();

        $snapshot = $collector->snapshot();
        self::assertEmpty($snapshot->counters);
        self::assertEmpty($snapshot->gauges);
        self::assertEmpty($snapshot->latencies);
    }

    public function testTrackerReturnsNullForUnknownOperation(): void
    {
        $collector = new InMemoryMetricsCollector();

        self::assertNull($collector->tracker('nonexistent'));
    }
}
