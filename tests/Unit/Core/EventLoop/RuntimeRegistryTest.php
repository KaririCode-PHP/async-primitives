<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\EventLoop;

use KaririCode\AsyncPrimitives\Contract\AsyncRuntime;
use KaririCode\AsyncPrimitives\Core\EventLoop\NativeRuntime;
use KaririCode\AsyncPrimitives\Core\EventLoop\RuntimeRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RuntimeRegistry::class)]
#[CoversClass(NativeRuntime::class)]
final class RuntimeRegistryTest extends TestCase
{
    #[Test]
    public function fallsBackToTheNativeRuntime(): void
    {
        self::assertInstanceOf(NativeRuntime::class, (new RuntimeRegistry())->detect());
    }

    #[Test]
    public function theFirstAvailableCandidateWins(): void
    {
        $registry = new RuntimeRegistry($this->runtime('absent', false), $this->runtime('custom', true), $this->runtime('later', true));

        self::assertSame('custom', $registry->detect()->name);
    }

    #[Test]
    public function detectionIsRememberedPerInstance(): void
    {
        $registry = new RuntimeRegistry($this->runtime('custom', true));

        self::assertSame($registry->detect(), $registry->detect());
    }

    #[Test]
    public function theFallbackIsRememberedToo(): void
    {
        $registry = new RuntimeRegistry($this->runtime('missing', false));

        self::assertSame($registry->detect(), $registry->detect(), 'one NativeRuntime per registry, not one per call');
    }

    #[Test]
    public function candidatesMayBeNamed(): void
    {
        $registry = new RuntimeRegistry(swoole: $this->runtime('swoole', false), revolt: $this->runtime('revolt', true));

        self::assertSame('revolt', $registry->detect()->name);
    }

    #[Test]
    public function registriesDoNotShareTheirDecision(): void
    {
        $custom = new RuntimeRegistry($this->runtime('custom', true));
        $plain = new RuntimeRegistry();

        self::assertSame('custom', $custom->detect()->name);
        self::assertSame('native', $plain->detect()->name, 'no process-wide state carries the first decision over');
    }

    #[Test]
    public function capabilitiesDescribeTheDetectedRuntime(): void
    {
        $capabilities = (new RuntimeRegistry())->capabilities();

        self::assertSame('native', $capabilities['name']);
        self::assertSame(['name', 'coroutines', 'signals', 'timers'], array_keys($capabilities));
        self::assertSame('native', $capabilities['name']);
        self::assertFalse($capabilities['coroutines']);
        self::assertSame(\function_exists('pcntl_signal'), $capabilities['signals']);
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

            public function delay(int $milliseconds, callable $callback): int
            {
                return 0;
            }

            public function cancel(string|int $timerId): void {}
        };
    }
}
