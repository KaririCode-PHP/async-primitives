<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Property;

use Eris\Generators;
use Eris\TestTrait;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use KaririCode\AsyncPrimitives\Monitor\LatencyTracker;
use KaririCode\AsyncPrimitives\Pool\PoolConfiguration;
use KaririCode\AsyncPrimitives\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Timeout\TimeoutConfiguration;
use PHPUnit\Framework\TestCase;

/**
 * Configuration objects exist only with legal values, and latency percentiles stay ordered.
 *
 * Property-based (Spec V4.3.3 §19.3): each property runs over generated
 * inputs; a failure is shrunk to the smallest counterexample, and ERIS_SEED
 * reproduces a run.
 */
final class ConfigurationPropertiesTest extends TestCase
{
    use TestTrait;

    public function testAPoolConfigurationExistsExactlyWhenItsSizesMakeSense(): void
    {
        $this->forAll(Generators::choose(-3, 12), Generators::choose(-3, 12), Generators::choose(-5, 600))
            ->then(function (int $min, int $max, int $idle): void {
                $legal = $min >= 0 && $max >= 1 && $min <= $max && $idle >= 0;

                self::assertSame($legal, self::constructs(static fn() => new PoolConfiguration(minSize: $min, maxSize: $max, maxIdleTimeSec: $idle)));
            });
    }

    public function testARetryConfigurationAllowsAtLeastOneCall(): void
    {
        $this->forAll(Generators::choose(-5, 10))
            ->then(function (int $attempts): void {
                self::assertSame($attempts >= 1, self::constructs(static fn() => new RetryConfiguration(new FixedBackoff(1), $attempts)));
            });
    }

    public function testATimeoutIsPositive(): void
    {
        $this->forAll(Generators::choose(-100, 100))
            ->then(function (int $tenths): void {
                self::assertSame($tenths > 0, self::constructs(static fn() => new TimeoutConfiguration($tenths / 10)));
            });
    }

    public function testPercentilesAreOrderedAndInsideTheObservedRange(): void
    {
        $this->forAll(Generators::seq(Generators::choose(1, 10_000)))
            ->then(function (array $samples): void {
                if ($samples === []) {
                    $this->addToAssertionCount(1);

                    return;
                }
                $tracker = new LatencyTracker();
                foreach ($samples as $sample) {
                    $tracker->record((float) $sample);
                }

                self::assertLessThanOrEqual($tracker->p95(), $tracker->p50());
                self::assertLessThanOrEqual($tracker->p99(), $tracker->p95());
                self::assertGreaterThanOrEqual((float) min($samples), $tracker->p50());
                self::assertLessThanOrEqual((float) max($samples), $tracker->p99());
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
