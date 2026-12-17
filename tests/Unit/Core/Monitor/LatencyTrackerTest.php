<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Monitor;

use KaririCode\AsyncPrimitives\Core\Monitor\LatencyTracker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(LatencyTracker::class)]
final class LatencyTrackerTest extends TestCase
{
    #[Test]
    public function emptyTrackerReturnsZero(): void
    {
        $tracker = new LatencyTracker();

        self::assertSame(0.0, $tracker->p50());
        self::assertSame(0.0, $tracker->p95());
        self::assertSame(0.0, $tracker->p99());
        self::assertSame(0.0, $tracker->average());
        self::assertSame(0, $tracker->count());
    }

    #[Test]
    public function percentilesOnKnownDistribution(): void
    {
        $tracker = new LatencyTracker();

        for ($i = 1; $i <= 100; ++$i) {
            $tracker->record((float) $i);
        }

        self::assertSame(50.0, $tracker->p50());
        self::assertSame(95.0, $tracker->p95());
        self::assertSame(99.0, $tracker->p99());
    }

    #[Test]
    public function averageCalculation(): void
    {
        $tracker = new LatencyTracker();
        $tracker->record(10.0);
        $tracker->record(20.0);
        $tracker->record(30.0);

        self::assertSame(20.0, $tracker->average());
    }

    #[Test]
    public function countTracksAllRecords(): void
    {
        $tracker = new LatencyTracker();
        $tracker->record(1.0);
        $tracker->record(2.0);
        $tracker->record(3.0);

        self::assertSame(3, $tracker->count());
    }

    #[Test]
    public function reservoirEvictsOldValues(): void
    {
        $tracker = new LatencyTracker(reservoirSize: 5);

        for ($i = 1; $i <= 10; ++$i) {
            $tracker->record((float) $i);
        }

        // Only last 5 values (6-10) should be in the reservoir
        self::assertSame(10, $tracker->count());
        self::assertGreaterThanOrEqual(6.0, $tracker->p50());
    }

    #[Test]
    public function resetClearsAllData(): void
    {
        $tracker = new LatencyTracker();
        $tracker->record(100.0);
        $tracker->reset();

        self::assertSame(0, $tracker->count());
        self::assertSame(0.0, $tracker->average());
    }
}
