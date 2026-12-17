<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Property;

use Eris\Generators;
use Eris\TestTrait;
use KaririCode\AsyncPrimitives\Core\Monitor\LatencyTracker;
use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutConfiguration;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Configuration objects exist only with legal values, and latency percentiles stay ordered.
 *
 * Property-based (Spec V4.3.3 §19.3): each property runs over generated
 * inputs; a failure is shrunk to the smallest counterexample, and ERIS_SEED
 * reproduces a run.
 */
#[CoversClass(PoolConfiguration::class)]
#[CoversClass(RetryConfiguration::class)]
#[CoversClass(TimeoutConfiguration::class)]
#[CoversClass(LatencyTracker::class)]
#[CoversClass(FixedBackoff::class)]
#[CoversClass(InvalidConfigurationException::class)]
final class ConfigurationPropertiesTest extends TestCase
{
    use TestTrait;

    #[Test]
    public function aPoolConfigurationExistsExactlyWhenItsSizesMakeSense(): void
    {
        $this->forAll(Generators::choose(-3, 12), Generators::choose(-3, 12), Generators::choose(-5, 600))
            ->then(function (int $min, int $max, int $idle): void {
                $legal = $min >= 0 && $max >= 1 && $min <= $max && $idle >= 0;

                self::assertSame($legal, self::constructs(static fn() => new PoolConfiguration(minSize: $min, maxSize: $max, maxIdleTimeSec: $idle)));
            });
    }

    #[Test]
    public function aRetryConfigurationAllowsAtLeastOneCall(): void
    {
        $this->forAll(Generators::choose(-5, 10))
            ->then(function (int $attempts): void {
                self::assertSame($attempts >= 1, self::constructs(static fn() => new RetryConfiguration(new FixedBackoff(1), $attempts)));
            });
    }

    #[Test]
    public function aTimeoutIsPositive(): void
    {
        $this->forAll(Generators::choose(-100, 100))
            ->then(function (int $tenths): void {
                self::assertSame($tenths > 0, self::constructs(static fn() => new TimeoutConfiguration($tenths / 10)));
            });
    }

    #[Test]
    public function percentilesAreOrderedAndInsideTheObservedRange(): void
    {
        $this->forAll(Generators::seq(Generators::choose(1, 10_000)))
            ->then(function (array $samples): void {
                $durations = array_map(static fn(int $sample): float => (float) $sample, array_filter($samples, is_int(...)));
                if ($durations === []) {
                    $this->addToAssertionCount(1);

                    return;
                }
                $tracker = new LatencyTracker();
                foreach ($durations as $duration) {
                    $tracker->record($duration);
                }

                self::assertLessThanOrEqual($tracker->p95(), $tracker->p50());
                self::assertLessThanOrEqual($tracker->p99(), $tracker->p95());
                self::assertGreaterThanOrEqual(min($durations), $tracker->p50());
                self::assertLessThanOrEqual(max($durations), $tracker->p99());
            });
    }

    private static function constructs(\Closure $build): bool
    {
        try {
            $build();

            return true;
        } catch (InvalidConfigurationException) {
            return false;
        }
    }
}
