<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Retry;

use KaririCode\AsyncPrimitives\Core\Retry\ExponentialBackoff;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExponentialBackoff::class)]
final class ExponentialBackoffTest extends TestCase
{
    #[Test]
    public function defaultParametersProduceExpectedFirstDelay(): void
    {
        $backoff = new ExponentialBackoff(baseDelayMs: 100, jitterFactor: 0.0);

        self::assertSame(100, $backoff->calculateDelay(1));
    }

    #[Test]
    public function delayDoublesWithDefaultMultiplier(): void
    {
        $backoff = new ExponentialBackoff(
            baseDelayMs: 100,
            multiplier: 2.0,
            jitterFactor: 0.0,
        );

        self::assertSame(100, $backoff->calculateDelay(1));
        self::assertSame(200, $backoff->calculateDelay(2));
        self::assertSame(400, $backoff->calculateDelay(3));
    }

    #[Test]
    public function delayNeverExceedsMaximum(): void
    {
        $backoff = new ExponentialBackoff(
            baseDelayMs: 1_000,
            maxDelayMs: 5_000,
            jitterFactor: 0.0,
        );

        self::assertSame(5_000, $backoff->calculateDelay(10));
    }

    #[Test]
    public function jitterAddsRandomness(): void
    {
        $backoff = new ExponentialBackoff(
            baseDelayMs: 1_000,
            jitterFactor: 0.5,
        );

        $delays = array_map(fn() => $backoff->calculateDelay(3), range(1, 100));
        $unique = array_unique($delays);

        // With jitter, we expect variation across 100 samples
        self::assertGreaterThan(1, count($unique));
    }

    #[Test]
    public function hasJitterReturnsTrueWhenFactorIsPositive(): void
    {
        self::assertTrue((new ExponentialBackoff(jitterFactor: 0.1))->hasJitter());
    }

    #[Test]
    public function hasJitterReturnsFalseWhenFactorIsZero(): void
    {
        self::assertFalse((new ExponentialBackoff(jitterFactor: 0.0))->hasJitter());
    }

    #[Test]
    public function getBaseDelayReturnsConfiguredValue(): void
    {
        $backoff = new ExponentialBackoff(baseDelayMs: 250);

        self::assertSame(250, $backoff->baseDelayMs);
    }

    #[Test]
    public function getMaxDelayReturnsConfiguredValue(): void
    {
        $backoff = new ExponentialBackoff(maxDelayMs: 15_000);

        self::assertSame(15_000, $backoff->maxDelayMs);
    }

    #[DataProvider('multiplierProvider')]
    #[Test]
    public function customMultiplier(float $multiplier, int $expected): void
    {
        $backoff = new ExponentialBackoff(
            baseDelayMs: 100,
            multiplier: $multiplier,
            jitterFactor: 0.0,
        );

        self::assertSame($expected, $backoff->calculateDelay(3));
    }

    /** @return array<string, array{float, int}> */
    public static function multiplierProvider(): array
    {
        return [
            'double' => [2.0, 400],
            'triple' => [3.0, 900],
            'half' => [1.5, 225],
        ];
    }
}
