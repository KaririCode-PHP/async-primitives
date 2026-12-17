<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Monitor;

use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsCollector;
use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsSnapshot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryMetricsCollector::class)]
#[CoversClass(InMemoryMetricsSnapshot::class)]
final class InMemoryMetricsCollectorTest extends TestCase
{
    #[Test]
    public function recordLatencyCreatesTracker(): void
    {
        $collector = new InMemoryMetricsCollector();
        $collector->recordLatency('db.query', 12.5);
        $collector->recordLatency('db.query', 15.0);

        $tracker = $collector->tracker('db.query');
        self::assertNotNull($tracker);
        self::assertSame(2, $tracker->count());
    }

    #[Test]
    public function incrementAccumulatesCounters(): void
    {
        $collector = new InMemoryMetricsCollector();
        $collector->increment('retry.attempt');
        $collector->increment('retry.attempt', 3);

        $snapshot = $collector->snapshot();
        self::assertSame(4, $snapshot->counters['retry.attempt']);
    }

    #[Test]
    public function gaugeSetsCurrentValue(): void
    {
        $collector = new InMemoryMetricsCollector();
        $collector->gauge('pool.size', 5);
        $collector->gauge('pool.size', 8);

        $snapshot = $collector->snapshot();
        self::assertSame(8, $snapshot->gauges['pool.size']);
    }

    #[Test]
    public function snapshotCapturesTimestamp(): void
    {
        $collector = new InMemoryMetricsCollector();
        $snapshot = $collector->snapshot();

        self::assertInstanceOf(\DateTimeImmutable::class, $snapshot->capturedAt);
    }

    #[Test]
    public function snapshotContainsP95Latencies(): void
    {
        $collector = new InMemoryMetricsCollector();

        for ($i = 1; $i <= 100; ++$i) {
            $collector->recordLatency('api.call', (float) $i);
        }

        $snapshot = $collector->snapshot();
        self::assertArrayHasKey('api.call', $snapshot->latencies);
        self::assertSame(95.0, $snapshot->latencies['api.call']);
    }

    #[Test]
    public function resetClearsAll(): void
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

    #[Test]
    public function trackerReturnsNullForUnknownOperation(): void
    {
        $collector = new InMemoryMetricsCollector();

        self::assertNull($collector->tracker('nonexistent'));
    }
}
