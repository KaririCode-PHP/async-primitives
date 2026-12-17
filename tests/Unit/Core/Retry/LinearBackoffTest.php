<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Retry;

use KaririCode\AsyncPrimitives\Core\Retry\LinearBackoff;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinearBackoff::class)]
final class LinearBackoffTest extends TestCase
{
    #[Test]
    public function delayGrowsLinearly(): void
    {
        $backoff = new LinearBackoff(baseDelayMs: 100);

        self::assertSame(100, $backoff->calculateDelay(1));
        self::assertSame(200, $backoff->calculateDelay(2));
        self::assertSame(300, $backoff->calculateDelay(3));
    }

    #[Test]
    public function delayIsCappedAtMaximum(): void
    {
        $backoff = new LinearBackoff(baseDelayMs: 100, maxDelayMs: 250);

        self::assertSame(250, $backoff->calculateDelay(5));
    }

    #[Test]
    public function hasJitterReturnsFalse(): void
    {
        self::assertFalse((new LinearBackoff())->hasJitter());
    }
}
