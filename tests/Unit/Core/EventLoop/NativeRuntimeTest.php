<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\EventLoop;

use KaririCode\AsyncPrimitives\Core\EventLoop\NativeRuntime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\TestCase;

#[CoversClass(NativeRuntime::class)]
final class NativeRuntimeTest extends TestCase
{
    public function testItIsAlwaysAvailableWithInlineTimersAndNoCoroutines(): void
    {
        $runtime = new NativeRuntime();

        self::assertSame('native', $runtime->name);
        self::assertTrue($runtime->isAvailable());
        self::assertTrue($runtime->supportsTimers());
        self::assertFalse($runtime->supportsCoroutines());
        self::assertSame(\function_exists('pcntl_signal'), $runtime->supportsSignals());
    }

    public function testATimeOfZeroOrLessDoesNotWait(): void
    {
        $runtime = new NativeRuntime();
        $started = hrtime(true);

        $runtime->sleep(0);
        $runtime->sleep(-1_000);

        self::assertLessThan(0.05, (hrtime(true) - $started) / 1e9);
    }

    public function testSleepBlocksForTheGivenMilliseconds(): void
    {
        $started = hrtime(true);

        (new NativeRuntime())->sleep(30);

        self::assertGreaterThanOrEqual(0.03, (hrtime(true) - $started) / 1e9);
    }

    public function testATimerRunsInlineAfterItsDelayAndIdsDoNotRepeat(): void
    {
        $runtime = new NativeRuntime();
        $ran = [];

        $first = $runtime->delay(0, static function () use (&$ran): void {
            $ran[] = 'first';
        });
        $second = $runtime->delay(-5, static function () use (&$ran): void {
            $ran[] = 'second';
        });

        self::assertSame(['first', 'second'], $ran);
        self::assertSame([1, 2], [$first, $second]);
    }

    public function testCancellingAnUnknownOrFiredTimerIsIgnored(): void
    {
        $runtime = new NativeRuntime();
        $id = $runtime->delay(0, static fn(): null => null);

        $runtime->cancel($id);
        $runtime->cancel('not-a-timer');
        $runtime->cancel(999);

        self::assertSame(2, $runtime->delay(0, static fn(): null => null));
    }

    #[RequiresFunction('pcntl_alarm')]
    public function testASignalHandlerCanCancelATimerWhileItsDelayRuns(): void
    {
        $runtime = new NativeRuntime();
        $ran = false;
        $previousAsync = pcntl_async_signals(true);
        pcntl_signal(\SIGALRM, static function () use ($runtime): void {
            $runtime->cancel(1); // the timer below is the first of this runtime
        });
        pcntl_alarm(1);

        try {
            $runtime->delay(3_000, static function () use (&$ran): void {
                $ran = true;
            });
        } finally {
            pcntl_alarm(0);
            pcntl_signal(\SIGALRM, \SIG_DFL);
            pcntl_async_signals($previousAsync);
        }

        self::assertFalse($ran);
    }
}
