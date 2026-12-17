<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Monitor;

use KaririCode\AsyncPrimitives\Core\Monitor\LatencyTracker;
use KaririCode\AsyncPrimitives\Core\Monitor\ThroughputCalculator;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use KaririCode\AsyncPrimitives\Tests\Fixture\ManualClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The windows behind the latency and throughput figures: their sizes are
 * checked, and they keep exactly what they promise.
 */
#[CoversClass(LatencyTracker::class)]
#[CoversClass(ThroughputCalculator::class)]
#[CoversClass(InvalidConfigurationException::class)]
final class WindowBoundsTest extends TestCase
{
    #[Test]
    public function aLatencyWindowHoldsAtLeastOneObservation(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"reservoirSize" must be >= 1.');

        new LatencyTracker(0);
    }

    #[Test]
    public function aWindowOfOneKeepsTheLastObservation(): void
    {
        $tracker = new LatencyTracker(1);
        $tracker->record(10.0);
        $tracker->record(20.0);

        self::assertSame([20.0, 20.0], [$tracker->p50(), $tracker->average()]);
    }

    #[Test]
    public function anEvenWindowUsesEverySlot(): void
    {
        $tracker = new LatencyTracker(4);

        foreach ([1.0, 2.0, 3.0, 4.0, 5.0] as $duration) {
            $tracker->record($duration);
        }

        self::assertSame(3.5, $tracker->average(), '2, 3, 4 and 5 remain');
    }

    #[Test]
    public function theRingBufferKeepsTheMostRecentObservations(): void
    {
        $tracker = new LatencyTracker(3);

        foreach ([10.0, 20.0, 30.0, 40.0, 50.0] as $duration) {
            $tracker->record($duration);
        }

        self::assertSame(40.0, $tracker->average(), 'only 30, 40 and 50 remain');
        self::assertSame(30.0, $tracker->percentile(0.0));
        self::assertSame(50.0, $tracker->percentile(100.0));
        self::assertCount(5, $tracker, 'count() still counts every observation');
    }

    #[Test]
    public function percentilesFollowTheNearestRank(): void
    {
        $tracker = new LatencyTracker();

        foreach ([15.0, 20.0, 35.0, 40.0, 50.0] as $duration) {
            $tracker->record($duration);
        }

        self::assertSame(20.0, $tracker->percentile(25.0), 'rank ceil(1.25) = 2, not round(1.25) = 1');
        self::assertSame(20.0, $tracker->percentile(30.0));
        self::assertSame(20.0, $tracker->percentile(40.0));
        self::assertSame(35.0, $tracker->percentile(50.0));
        self::assertSame(50.0, $tracker->percentile(100.0));
        self::assertSame(15.0, $tracker->percentile(-10.0), 'below 0 reads the smallest');
        self::assertSame(50.0, $tracker->percentile(250.0), 'above 100 reads the largest');
    }

    #[Test]
    public function aThroughputWindowMustBeAPositiveFiniteSpan(): void
    {
        foreach ([0.0, -1.0, INF, NAN] as $window) {
            try {
                new ThroughputCalculator($window, new ManualClock());
                self::fail('window ' . $window . ' is refused');
            } catch (InvalidConfigurationException $e) {
                self::assertStringContainsString('"windowSeconds" must be a finite number above 0.', $e->getMessage());
            }
        }
    }

    #[Test]
    public function stampsLeaveTheWindowOldestFirst(): void
    {
        $clock = new ManualClock();
        $throughput = new ThroughputCalculator(10.0, $clock);

        $throughput->record();          // t = 0
        $clock->advance(5.0);
        $throughput->record();          // t = 5
        $throughput->record();

        self::assertSame(3, $throughput->totalInWindow());
        self::assertSame(0.3, $throughput->opsPerSecond());

        $clock->advance(5.0);           // t = 10: the first stamp is exactly at the edge
        self::assertSame(3, $throughput->totalInWindow());

        $clock->advance(0.001);
        self::assertSame(2, $throughput->totalInWindow());

        $clock->advance(5.0);
        self::assertSame(0, $throughput->totalInWindow());
        self::assertSame(0.0, $throughput->opsPerSecond());
    }

    #[Test]
    public function recordingAtAHighRateKeepsOnlyTheWindow(): void
    {
        $clock = new ManualClock();
        $throughput = new ThroughputCalculator(1.0, $clock);

        for ($i = 0; $i < 10_000; ++$i) {
            $throughput->record();
            $clock->advance(0.001);
        }

        self::assertLessThanOrEqual(1_001, $throughput->totalInWindow());
        self::assertGreaterThanOrEqual(999, $throughput->totalInWindow());
    }
}
