<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Retry;

use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FixedBackoff::class)]
final class FixedBackoffTest extends TestCase
{
    #[Test]
    public function delayIsConstantAcrossAttempts(): void
    {
        $backoff = new FixedBackoff(delayMs: 500);

        self::assertSame(500, $backoff->calculateDelay(1));
        self::assertSame(500, $backoff->calculateDelay(5));
        self::assertSame(500, $backoff->calculateDelay(100));
    }

    #[Test]
    public function maxDelayEqualsBaseDelay(): void
    {
        $backoff = new FixedBackoff(delayMs: 750);

        self::assertSame(750, $backoff->maxDelayMs);
        self::assertSame(750, $backoff->baseDelayMs);
    }

    #[Test]
    public function hasJitterReturnsFalse(): void
    {
        self::assertFalse((new FixedBackoff())->hasJitter());
    }
}
