<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Retry;

use KaririCode\AsyncPrimitives\Core\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\JitteredBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\JitterMode;
use KaririCode\AsyncPrimitives\Core\Retry\LinearBackoff;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * The bounds the backoff strategies promise: configurations that break them
 * are refused, jitter stays under the cap, and nothing overflows.
 */
#[CoversClass(ExponentialBackoff::class)]
#[CoversClass(LinearBackoff::class)]
#[CoversClass(FixedBackoff::class)]
#[CoversClass(JitteredBackoff::class)]
#[CoversClass(InvalidConfigurationException::class)]
final class BackoffBoundsTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): object, string}> */
    public static function invalidConfigurations(): iterable
    {
        yield 'exponential, negative base' => [static fn(): object => new ExponentialBackoff(baseDelayMs: -1), '"baseDelayMs" must be >= 0.'];
        yield 'exponential, cap below base' => [static fn(): object => new ExponentialBackoff(baseDelayMs: 500, maxDelayMs: 499), '"maxDelayMs" must be >= "baseDelayMs".'];
        yield 'exponential, shrinking multiplier' => [static fn(): object => new ExponentialBackoff(multiplier: 0.99), '"multiplier" must be a finite number >= 1.'];
        yield 'exponential, infinite multiplier' => [static fn(): object => new ExponentialBackoff(multiplier: INF), '"multiplier" must be a finite number >= 1.'];
        yield 'exponential, NaN multiplier' => [static fn(): object => new ExponentialBackoff(multiplier: NAN), '"multiplier" must be a finite number >= 1.'];
        yield 'exponential, negative jitter' => [static fn(): object => new ExponentialBackoff(jitterFactor: -0.01), '"jitterFactor" must be between 0 and 1.'];
        yield 'exponential, jitter above 1' => [static fn(): object => new ExponentialBackoff(jitterFactor: 1.01), '"jitterFactor" must be between 0 and 1.'];
        yield 'exponential, NaN jitter' => [static fn(): object => new ExponentialBackoff(jitterFactor: NAN), '"jitterFactor" must be between 0 and 1.'];
        yield 'linear, negative base' => [static fn(): object => new LinearBackoff(baseDelayMs: -1), '"baseDelayMs" must be >= 0.'];
        yield 'linear, cap below base' => [static fn(): object => new LinearBackoff(baseDelayMs: 200, maxDelayMs: 199), '"maxDelayMs" must be >= "baseDelayMs".'];
        yield 'fixed, negative delay' => [static fn(): object => new FixedBackoff(-1), '"delayMs" must be >= 0.'];
        yield 'jittered, negative base' => [static fn(): object => new JitteredBackoff(baseDelayMs: -1), '"baseDelayMs" must be >= 0.'];
        yield 'jittered, cap below base' => [static fn(): object => new JitteredBackoff(baseDelayMs: 100, maxDelayMs: 99), '"maxDelayMs" must be >= "baseDelayMs".'];
    }

    /** @param \Closure(): object $build */
    #[DataProvider('invalidConfigurations')]
    #[Group('fail-closed')]
    #[Test]
    public function aConfigurationThatBreaksItsBoundsIsRefused(\Closure $build, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);

        $build();
    }

    #[Test]
    public function theEdgesOfEachRangeAreAccepted(): void
    {
        self::assertSame(0, (new ExponentialBackoff(baseDelayMs: 0, maxDelayMs: 0, multiplier: 1.0, jitterFactor: 1.0))->calculateDelay(5));
        self::assertSame(250, (new ExponentialBackoff(baseDelayMs: 250, maxDelayMs: 250, multiplier: 1.0, jitterFactor: 0.0))->calculateDelay(9));
        self::assertSame(0, (new FixedBackoff(0))->calculateDelay(3));
        self::assertSame(300, (new LinearBackoff(baseDelayMs: 300, maxDelayMs: 300))->calculateDelay(4));
        self::assertSame(0, (new LinearBackoff(baseDelayMs: 0, maxDelayMs: 0))->calculateDelay(4));
        self::assertSame(1, (new JitteredBackoff(baseDelayMs: 1, maxDelayMs: 1))->calculateDelay(7));
    }

    #[Test]
    public function jitterTakesTimeOffTheDelaySoTheCapHoldsAndStillSpreads(): void
    {
        $randomizer = new Randomizer(new Xoshiro256StarStar(7));
        $backoff = new ExponentialBackoff(baseDelayMs: 100, multiplier: 2.0, maxDelayMs: 1_000, jitterFactor: 0.5, randomizer: $randomizer);
        $atCap = [];

        for ($i = 0; $i < 200; ++$i) {
            $first = $backoff->calculateDelay(1);
            self::assertGreaterThanOrEqual(50, $first);
            self::assertLessThanOrEqual(100, $first);

            $atCap[] = $backoff->calculateDelay(20);
        }

        self::assertGreaterThanOrEqual(500, min($atCap));
        self::assertLessThanOrEqual(1_000, max($atCap));
        self::assertGreaterThan(10, \count(array_unique($atCap)), 'clients at the cap still spread out');
    }

    #[Test]
    public function anAttemptBelowOneCountsAsTheFirst(): void
    {
        $exponential = new ExponentialBackoff(baseDelayMs: 100, jitterFactor: 0.0);
        $linear = new LinearBackoff(baseDelayMs: 100);
        $full = new JitteredBackoff(baseDelayMs: 100, mode: JitterMode::Full, randomizer: new Randomizer(new Xoshiro256StarStar(3)));

        foreach ([0, -1, PHP_INT_MIN] as $attempt) {
            self::assertSame(100, $exponential->calculateDelay($attempt));
            self::assertSame(100, $linear->calculateDelay($attempt));
            self::assertLessThanOrEqual(100, $full->calculateDelay($attempt));
        }
    }

    #[Test]
    public function hugeAttemptNumbersStayAtTheCapWithoutOverflow(): void
    {
        self::assertSame(30_000, (new ExponentialBackoff(jitterFactor: 0.0))->calculateDelay(PHP_INT_MAX));
        self::assertSame(10_000, (new LinearBackoff(baseDelayMs: 100, maxDelayMs: 10_000))->calculateDelay(PHP_INT_MAX));
        self::assertSame(\PHP_INT_MAX, (new LinearBackoff(baseDelayMs: 2, maxDelayMs: \PHP_INT_MAX))->calculateDelay(\PHP_INT_MAX));
        self::assertLessThanOrEqual(30_000, (new JitteredBackoff(mode: JitterMode::Equal))->calculateDelay(PHP_INT_MAX));
    }

    #[Test]
    public function linearGrowthStopsExactlyAtTheCap(): void
    {
        $backoff = new LinearBackoff(baseDelayMs: 300, maxDelayMs: 1_000);

        self::assertSame([300, 600, 900, 1_000, 1_000], array_map($backoff->calculateDelay(...), [1, 2, 3, 4, 5]));
    }

    #[Test]
    public function equalJitterNeverWaitsLessThanHalfOrMoreThanTheCap(): void
    {
        $backoff = new JitteredBackoff(baseDelayMs: 100, maxDelayMs: 30_000, mode: JitterMode::Equal, randomizer: new Randomizer(new Xoshiro256StarStar(11)));
        $seen = [];

        for ($i = 0; $i < 5_000; ++$i) {
            $seen[] = $backoff->calculateDelay(4); // cap 800
        }

        self::assertSame(400, min($seen), 'half the cap is reachable and nothing goes below it');
        self::assertSame(800, max($seen), 'the cap itself is reachable');
        self::assertGreaterThan(300, \count(array_unique($seen)), 'spread over the whole upper half');
    }

    #[Test]
    public function aDecorrelatedSequenceRestartsFromTheBaseAtAttemptOne(): void
    {
        $backoff = new JitteredBackoff(baseDelayMs: 100, maxDelayMs: 1_000_000, mode: JitterMode::Decorrelated, randomizer: new Randomizer(new Xoshiro256StarStar(5)));

        for ($attempt = 1; $attempt <= 12; ++$attempt) {
            $backoff->calculateDelay($attempt); // a long first sequence grows the previous delay
        }

        for ($i = 0; $i < 50; ++$i) {
            $first = $backoff->calculateDelay(1);
            self::assertGreaterThanOrEqual(100, $first);
            self::assertLessThanOrEqual(300, $first, 'a new sequence does not inherit the last one\'s delay');
        }
    }

    #[Test]
    public function aDecorrelatedDelayGrowsFromThePreviousOne(): void
    {
        $backoff = new JitteredBackoff(baseDelayMs: 100, maxDelayMs: 1_000_000, mode: JitterMode::Decorrelated, randomizer: new Randomizer(new Xoshiro256StarStar(9)));
        $previous = $backoff->calculateDelay(1);

        for ($attempt = 2; $attempt <= 10; ++$attempt) {
            $delay = $backoff->calculateDelay($attempt);
            self::assertGreaterThanOrEqual(100, $delay);
            self::assertLessThanOrEqual($previous * 3, $delay);
            $previous = $delay;
        }
    }

    #[Test]
    public function aDecorrelatedDelayCanTripleThePreviousOne(): void
    {
        $backoff = new JitteredBackoff(baseDelayMs: 100, maxDelayMs: 100_000_000, mode: JitterMode::Decorrelated, randomizer: new Randomizer(new Xoshiro256StarStar(21)));
        $beyondDouble = 0;

        for ($sequence = 0; $sequence < 20; ++$sequence) {
            $previous = $backoff->calculateDelay(1);

            for ($attempt = 2; $attempt <= 8; ++$attempt) {
                $delay = $backoff->calculateDelay($attempt);
                $beyondDouble += $delay > 2 * $previous ? 1 : 0;
                $previous = $delay;
            }
        }

        self::assertGreaterThan(10, $beyondDouble, 'the range reaches previous × 3, not just × 2');
    }

    #[Test]
    public function equalJitterTreatsAnAttemptBelowOneAsTheFirst(): void
    {
        $backoff = new JitteredBackoff(baseDelayMs: 100, maxDelayMs: 30_000, mode: JitterMode::Equal, randomizer: new Randomizer(new Xoshiro256StarStar(17)));
        $seen = [];

        for ($i = 0; $i < 200; ++$i) {
            $seen[] = $backoff->calculateDelay(0);
        }

        self::assertGreaterThanOrEqual(50, min($seen));
        self::assertGreaterThan(50, max($seen), 'the cap of attempt 1 (100 ms), not half of it');
    }

    #[Test]
    public function aDecorrelatedDelayIsCapped(): void
    {
        $backoff = new JitteredBackoff(baseDelayMs: 900, maxDelayMs: 1_000, mode: JitterMode::Decorrelated, randomizer: new Randomizer(new Xoshiro256StarStar(13)));

        for ($attempt = 1; $attempt <= 20; ++$attempt) {
            self::assertLessThanOrEqual(1_000, $backoff->calculateDelay($attempt));
        }
    }

    #[Test]
    public function aZeroBaseStillWaitsAtLeastOneMillisecondUnderTheCap(): void
    {
        $backoff = new JitteredBackoff(baseDelayMs: 0, maxDelayMs: 50, mode: JitterMode::Full, randomizer: new Randomizer(new Xoshiro256StarStar(1)));

        self::assertSame(1, $backoff->calculateDelay(1));
        self::assertSame(0, (new JitteredBackoff(baseDelayMs: 0, maxDelayMs: 0))->calculateDelay(3), 'a 0 ms cap wins over the 1 ms floor');
    }
}
