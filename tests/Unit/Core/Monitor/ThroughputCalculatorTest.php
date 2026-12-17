<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Monitor;

use KaririCode\AsyncPrimitives\Core\Monitor\ThroughputCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ThroughputCalculator::class)]
final class ThroughputCalculatorTest extends TestCase
{
    public function testEmptyCalculatorReturnsZero(): void
    {
        $calc = new ThroughputCalculator();

        self::assertSame(0.0, $calc->opsPerSecond());
        self::assertSame(0, $calc->totalInWindow());
    }

    public function testRecordIncrementsCount(): void
    {
        $calc = new ThroughputCalculator(windowSeconds: 60.0);
        $calc->record();
        $calc->record();
        $calc->record();

        self::assertSame(3, $calc->totalInWindow());
    }

    public function testOpsPerSecondCalculation(): void
    {
        $calc = new ThroughputCalculator(windowSeconds: 10.0);

        for ($i = 0; $i < 50; ++$i) {
            $calc->record();
        }

        // 50 ops / 10 sec window = 5 ops/sec
        self::assertEqualsWithDelta(5.0, $calc->opsPerSecond(), 0.5);
    }

    public function testResetClearsAll(): void
    {
        $calc = new ThroughputCalculator();
        $calc->record();
        $calc->reset();

        self::assertSame(0, $calc->totalInWindow());
    }
}
