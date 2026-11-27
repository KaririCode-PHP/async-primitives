<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\EventLoop;

use KaririCode\AsyncPrimitives\Contract\AsyncRuntime;
use KaririCode\AsyncPrimitives\EventLoop\NativeRuntime;
use KaririCode\AsyncPrimitives\EventLoop\RuntimeRegistry;
use PHPUnit\Framework\TestCase;

final class RuntimeRegistryTest extends TestCase
{
    public function testFallsBackToTheNativeRuntime(): void
    {
        self::assertInstanceOf(NativeRuntime::class, (new RuntimeRegistry())->detect());
    }

    public function testTheFirstAvailableCandidateWins(): void
    {
        $registry = new RuntimeRegistry($this->runtime('absent', false), $this->runtime('custom', true), $this->runtime('later', true));

        self::assertSame('custom', $registry->detect()->name);
    }

    public function testDetectionIsRememberedPerInstance(): void
    {
        $registry = new RuntimeRegistry($this->runtime('custom', true));

        self::assertSame($registry->detect(), $registry->detect());
    }

    public function testRegistriesDoNotShareTheirDecision(): void
    {
        $custom = new RuntimeRegistry($this->runtime('custom', true));
        $plain = new RuntimeRegistry();

        self::assertSame('custom', $custom->detect()->name);
        self::assertSame('native', $plain->detect()->name, 'no process-wide state carries the first decision over');
    }

    public function testCapabilitiesDescribeTheDetectedRuntime(): void
    {
        $capabilities = (new RuntimeRegistry())->capabilities();

        self::assertSame('native', $capabilities['name']);
        self::assertFalse($capabilities['coroutines']);
        self::assertTrue($capabilities['timers']);
    }

    private function runtime(string $name, bool $available): AsyncRuntime
    {
        return new class ($name, $available) implements AsyncRuntime {
            public function __construct(public readonly string $name, private readonly bool $available) {}

            public function isAvailable(): bool
            {
                return $this->available;
            }

            public function supportsCoroutines(): bool
            {
                return false;
            }

            public function supportsSignals(): bool
            {
                return false;
            }

            public function supportsTimers(): bool
            {
                return true;
            }

            public function sleep(int $milliseconds): void {}

            public function delay(int $milliseconds, callable $callback): string|int
            {
                return 0;
            }

            public function cancel(string|int $timerId): void {}
        };
    }
}
