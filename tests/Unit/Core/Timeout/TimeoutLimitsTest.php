<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Timeout;

use KaririCode\AsyncPrimitives\Core\Promise\PromiseTimeout;
use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutConfiguration;
use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutExecutor;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use KaririCode\AsyncPrimitives\Exception\TimeoutException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Limits that cannot be honoured are refused, limits beyond alarm()'s range
 * are held, and PromiseTimeout behaves as TimeoutExecutor does (ADR-009).
 */
#[CoversClass(TimeoutExecutor::class)]
#[CoversClass(TimeoutConfiguration::class)]
#[CoversClass(PromiseTimeout::class)]
#[CoversClass(TimeoutException::class)]
#[CoversClass(InvalidConfigurationException::class)]
final class TimeoutLimitsTest extends TestCase
{
    /** @return iterable<string, array{float}> */
    public static function unusableLimits(): iterable
    {
        yield 'zero' => [0.0];
        yield 'negative' => [-1.0];
        yield 'infinite' => [INF];
        yield 'not a number' => [NAN];
    }

    #[DataProvider('unusableLimits')]
    #[Group('fail-closed')]
    #[Test]
    public function theConfigurationRefusesALimitItCannotHonour(float $seconds): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"defaultSeconds" must be a finite number above 0.');

        new TimeoutConfiguration($seconds);
    }

    #[DataProvider('unusableLimits')]
    #[Group('fail-closed')]
    #[Test]
    public function aPerCallLimitIsCheckedTheSameWay(float $seconds): void
    {
        // The operation would throw a LogicException instead, had it run under the refused limit
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"overrideSeconds" must be a finite number above 0.');

        (new TimeoutExecutor())->execute(static fn(): never => throw new \LogicException('ran under a refused limit'), $seconds);
    }

    #[DataProvider('unusableLimits')]
    #[Group('fail-closed')]
    #[Test]
    public function promiseTimeoutRefusesThemToo(float $seconds): void
    {
        $this->expectException(InvalidConfigurationException::class);

        PromiseTimeout::withTimeout(static fn(): string => 'never runs', $seconds);
    }

    #[RequiresFunction('pcntl_alarm')]
    #[Test]
    public function aLimitBeyondTheAlarmRangeIsHeldNotWrapped(): void
    {
        $armed = (new TimeoutExecutor())->execute(static function (): int {
            $left = pcntl_alarm(0);
            pcntl_alarm($left);

            return $left;
        }, 1e12);

        self::assertSame(2_147_483_647, $armed);
        self::assertSame(0, pcntl_alarm(0), 'the alarm is cleared afterwards');
    }

    #[Group('fail-closed')]
    #[RequiresFunction('pcntl_alarm')]
    #[Test]
    public function promiseTimeoutInterruptsALongOperation(): void
    {
        $started = hrtime(true);

        try {
            PromiseTimeout::withTimeout(static function (): string {
                usleep(3_000_000);

                return 'too late';
            }, 1.0);
            self::fail('the operation is interrupted');
        } catch (TimeoutException $e) {
            self::assertFalse($e->operationCompleted);
            self::assertSame(1200, $e->getCode());
        }

        self::assertLessThan(2.5, (hrtime(true) - $started) / 1e9, 'interrupted, not waited out');
    }

    #[RequiresFunction('pcntl_signal_get_handler')]
    #[Test]
    public function aClosureHandlerInstalledBeforeIsRestored(): void
    {
        $handler = static function (): void {};
        pcntl_signal(\SIGALRM, $handler);

        try {
            (new TimeoutExecutor())->execute(static fn(): string => 'done', 5.0);

            self::assertSame($handler, pcntl_signal_get_handler(\SIGALRM));
        } finally {
            pcntl_signal(\SIGALRM, \SIG_DFL);
        }
    }

    #[Test]
    public function theContextNamesTheOperationInTheReport(): void
    {
        $executor = new TimeoutExecutor(new TimeoutConfiguration(0.001, 'invoice render'));
        $caught = null;

        $fiber = new \Fiber(static function () use ($executor, &$caught): void {
            try {
                $executor->execute(static function (): void {
                    usleep(20_000);
                });
            } catch (TimeoutException $e) {
                $caught = $e;
            }
        });
        $fiber->start();

        self::assertInstanceOf(TimeoutException::class, $caught);
        self::assertSame('invoice render', $caught->operation);
        self::assertStringStartsWith('[AP_1201] The operation finished over', $caught->getMessage());
        self::assertSame(0.001, $caught->limitSeconds);
    }
}
