<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Clock;

use KaririCode\AsyncPrimitives\Core\Clock\SystemClock;
use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsCollector;
use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsSnapshot;
use KaririCode\AsyncPrimitives\Core\Monitor\LatencyTracker;
use KaririCode\AsyncPrimitives\Core\Monitor\ThroughputCalculator;
use KaririCode\AsyncPrimitives\Core\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\JitteredBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\JitterMode;
use KaririCode\AsyncPrimitives\Tests\Fixture\ManualClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/** Spec V4.3.3 §19.2: time and randomness cross the boundary through injectable doubles. */
#[CoversClass(SystemClock::class)]
#[CoversClass(InMemoryMetricsCollector::class)]
#[CoversClass(InMemoryMetricsSnapshot::class)]
#[CoversClass(ThroughputCalculator::class)]
#[CoversClass(LatencyTracker::class)]
#[CoversClass(ExponentialBackoff::class)]
#[CoversClass(JitteredBackoff::class)]
final class DeterminismTest extends TestCase
{
    #[Test]
    public function theSystemClockReadsTheWallClock(): void
    {
        $before = new \DateTimeImmutable();
        $now = (new SystemClock())->now();

        self::assertGreaterThanOrEqual($before, $now);
        self::assertLessThan(2, $now->getTimestamp() - $before->getTimestamp());
    }

    #[Test]
    public function theSameSeedGivesTheSameJitter(): void
    {
        $delays = static fn(): array => array_map(
            (new JitteredBackoff(100, 10_000, JitterMode::Full, new Randomizer(new Xoshiro256StarStar(42))))->calculateDelay(...),
            [1, 2, 3, 4, 5],
        );

        self::assertSame($delays(), $delays());
    }

    #[Test]
    public function exponentialJitterIsReproducibleToo(): void
    {
        $backoff = static fn(): ExponentialBackoff => new ExponentialBackoff(100, 2.0, 10_000, 0.5, new Randomizer(new Xoshiro256StarStar(7)));

        self::assertSame($backoff()->calculateDelay(3), $backoff()->calculateDelay(3));
    }

    #[Test]
    public function snapshotsAreStampedByTheInjectedClock(): void
    {
        $clock = new ManualClock('2026-10-01 08:30:00');

        self::assertSame('2026-10-01 08:30:00', (new InMemoryMetricsCollector($clock))->snapshot()->capturedAt->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function throughputWindowMovesWithTheClockNotWithSleep(): void
    {
        $clock = new ManualClock();
        $throughput = new ThroughputCalculator(windowSeconds: 10.0, clock: $clock);

        $throughput->record();
        $throughput->record();
        self::assertSame(2, $throughput->totalInWindow());

        $clock->advance(11.0);

        self::assertSame(0, $throughput->totalInWindow(), 'both events left the 10 s window');
    }
}
