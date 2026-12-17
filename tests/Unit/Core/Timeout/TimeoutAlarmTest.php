<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Timeout;

use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutConfiguration;
use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutExecutor;
use KaririCode\AsyncPrimitives\Exception\TimeoutException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * How hard mode arms, restores and re-arms SIGALRM (ADR-009, SPEC-001 §5).
 */
#[CoversClass(TimeoutExecutor::class)]
#[CoversClass(TimeoutConfiguration::class)]
#[CoversClass(TimeoutException::class)]
#[RequiresFunction('pcntl_alarm')]
final class TimeoutAlarmTest extends TestCase
{
    #[Test]
    public function aFractionalLimitIsRoundedUpToWholeSeconds(): void
    {
        self::assertSame(2, (new TimeoutExecutor())->execute(self::secondsArmed(...), 1.2));
        self::assertSame(1, (new TimeoutExecutor())->execute(self::secondsArmed(...), 0.3), 'never a 0 s alarm, which would arm nothing');
    }

    #[Test]
    public function insideAFiberNoAlarmIsArmed(): void
    {
        $armed = null;
        $fiber = new \Fiber(static function () use (&$armed): void {
            $armed = (new TimeoutExecutor())->execute(self::secondsArmed(...), 5.0);
        });
        $fiber->start();

        self::assertSame(0, $armed, 'one process-wide alarm cannot serve concurrent fibers');
    }

    #[Test]
    public function theAsyncSignalSettingIsRestored(): void
    {
        $previous = pcntl_async_signals(false);

        try {
            $during = (new TimeoutExecutor())->execute(static fn(): bool => pcntl_async_signals(), 5.0);

            self::assertTrue($during, 'on while the operation runs, so the alarm can interrupt it');
            self::assertFalse(pcntl_async_signals(), 'off again afterwards');
        } finally {
            pcntl_async_signals($previous);
        }
    }

    #[Test]
    public function anIgnoredAlarmStaysIgnored(): void
    {
        pcntl_signal(\SIGALRM, \SIG_IGN);

        try {
            (new TimeoutExecutor())->execute(static fn(): string => 'done', 5.0);

            self::assertSame(\SIG_IGN, pcntl_signal_get_handler(\SIGALRM));
        } finally {
            pcntl_signal(\SIGALRM, \SIG_DFL);
        }
    }

    #[Test]
    public function anOuterLimitThatRanOutDuringAnInnerCallStillFiresAtOnce(): void
    {
        $executor = new TimeoutExecutor();
        $started = hrtime(true);

        try {
            $executor->execute(static function () use ($executor): string {
                // The outer second runs out while the inner call holds the alarm
                $executor->execute(static function (): void {
                    usleep(1_200_000);
                }, 5.0);
                usleep(3_000_000);

                return 'not reached';
            }, 1.0);
            self::fail('the outer limit interrupts');
        } catch (TimeoutException $e) {
            self::assertSame(1200, $e->getCode());
            self::assertSame(1.0, $e->limitSeconds);
        }

        $elapsed = (hrtime(true) - $started) / 1e9;
        self::assertGreaterThan(2.0, $elapsed, 're-armed for the 1 s minimum after the inner call');
        self::assertLessThan(2.9, $elapsed, 'not for the inner call\'s duration on top');
    }

    /** Seconds left on the alarm armed around the operation; the alarm is put back. */
    private static function secondsArmed(): int
    {
        $left = pcntl_alarm(0);
        pcntl_alarm($left);

        return $left;
    }
}
