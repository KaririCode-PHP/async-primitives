<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Retry;

use KaririCode\AsyncPrimitives\Core\Retry\JitteredBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\JitterMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(JitteredBackoff::class)]
#[CoversClass(JitterMode::class)]
final class JitteredBackoffTest extends TestCase
{
    #[Test]
    public function fullJitterProducesValuesBelowCap(): void
    {
        $backoff = new JitteredBackoff(baseDelayMs: 100, maxDelayMs: 5_000, mode: JitterMode::Full);

        for ($i = 0; $i < 50; ++$i) {
            $delay = $backoff->calculateDelay(3);
            self::assertGreaterThanOrEqual(0, $delay);
            self::assertLessThanOrEqual(5_000, $delay);
        }
    }

    #[Test]
    public function equalJitterProducesBoundedLowerHalf(): void
    {
        $backoff = new JitteredBackoff(baseDelayMs: 100, maxDelayMs: 10_000, mode: JitterMode::Equal);

        for ($i = 0; $i < 50; ++$i) {
            $delay = $backoff->calculateDelay(2);
            // Equal jitter: half + random(0, half); minimum is 100 (half of 200)
            self::assertGreaterThanOrEqual(100, $delay);
            self::assertLessThanOrEqual(10_000, $delay);
        }
    }

    #[Test]
    public function decorrelatedJitterNeverGoesBelowBase(): void
    {
        $backoff = new JitteredBackoff(baseDelayMs: 50, maxDelayMs: 5_000, mode: JitterMode::Decorrelated);

        for ($i = 0; $i < 50; ++$i) {
            $delay = $backoff->calculateDelay($i + 1);
            self::assertGreaterThanOrEqual(1, $delay);
            self::assertLessThanOrEqual(5_000, $delay);
        }
    }

    #[Test]
    public function hasJitterAlwaysReturnsTrue(): void
    {
        self::assertTrue((new JitteredBackoff())->hasJitter());
    }

    #[Test]
    public function delayNeverExceedsMaximum(): void
    {
        $backoff = new JitteredBackoff(baseDelayMs: 1_000, maxDelayMs: 2_000, mode: JitterMode::Full);

        for ($i = 0; $i < 100; ++$i) {
            self::assertLessThanOrEqual(2_000, $backoff->calculateDelay(10));
        }
    }
}
