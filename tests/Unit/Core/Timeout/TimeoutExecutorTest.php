<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Timeout;

use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutConfiguration;
use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutExecutor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimeoutExecutor::class)]
#[CoversClass(TimeoutConfiguration::class)]
final class TimeoutExecutorTest extends TestCase
{
    #[Test]
    public function fastOperationSucceeds(): void
    {
        $executor = new TimeoutExecutor(
            config: new TimeoutConfiguration(defaultSeconds: 10.0),
        );

        $result = $executor->execute(fn() => 'done');

        self::assertSame('done', $result);
    }

    #[Test]
    public function overrideSecondsIsRespected(): void
    {
        $executor = new TimeoutExecutor(
            config: new TimeoutConfiguration(defaultSeconds: 1.0),
        );

        // Override to a very generous timeout
        $result = $executor->execute(fn() => 'ok', overrideSeconds: 60.0);

        self::assertSame('ok', $result);
    }

    #[Test]
    public function configurationDefaults(): void
    {
        $config = new TimeoutConfiguration();

        self::assertSame(30.0, $config->defaultSeconds);
        self::assertSame('', $config->message);
    }

    #[Test]
    public function configurationCustomValues(): void
    {
        $config = new TimeoutConfiguration(
            defaultSeconds: 5.0,
            message: 'API call timed out',
        );

        self::assertSame(5.0, $config->defaultSeconds);
        self::assertSame('API call timed out', $config->message);
    }

    #[Group('fail-closed')]
    #[\PHPUnit\Framework\Attributes\RequiresFunction('pcntl_alarm')]
    #[Test]
    public function hardModeInterruptsALongOperation(): void
    {
        $executor = new TimeoutExecutor(new TimeoutConfiguration(defaultSeconds: 1.0));
        $start = microtime(true);

        try {
            $executor->execute(static function (): void {
                $deadline = microtime(true) + 5.0;

                while (microtime(true) < $deadline) {
                    // busy work, interruptible between opcodes
                }
            });
            self::fail('TimeoutException expected');
        } catch (\KaririCode\AsyncPrimitives\Exception\TimeoutException $e) {
            self::assertLessThan(3.0, microtime(true) - $start);
            self::assertStringNotContainsString('not interrupted', $e->getMessage());
            self::assertFalse($e->operationCompleted);
        }
    }

    #[\PHPUnit\Framework\Attributes\RequiresFunction('pcntl_alarm')]
    #[Test]
    public function signalStateIsRestored(): void
    {
        $handlerBefore = pcntl_signal_get_handler(\SIGALRM);
        $asyncBefore = pcntl_async_signals();

        (new TimeoutExecutor())->execute(static fn(): string => 'done');

        self::assertSame($handlerBefore, pcntl_signal_get_handler(\SIGALRM));
        self::assertSame($asyncBefore, pcntl_async_signals());
        self::assertSame(0, pcntl_alarm(0));
    }

    #[\PHPUnit\Framework\Attributes\RequiresFunction('pcntl_alarm')]
    #[Test]
    public function nestedExecutionKeepsTheOuterAlarm(): void
    {
        $executor = new TimeoutExecutor();
        $outerRemaining = null;

        $executor->execute(static function () use ($executor, &$outerRemaining): void {
            $executor->execute(static fn(): string => 'inner', 1.0);
            $outerRemaining = pcntl_alarm(0);
        }, 30.0);

        self::assertGreaterThanOrEqual(28, $outerRemaining);
    }

    #[Group('fail-closed')]
    #[Test]
    public function insideAFiberALateResultIsReportedAsNotInterrupted(): void
    {
        $executor = new TimeoutExecutor(new TimeoutConfiguration(defaultSeconds: 0.01));
        $caught = null;

        $fiber = new \Fiber(static function () use ($executor, &$caught): void {
            try {
                $executor->execute(static function (): void {
                    usleep(50_000);
                });
            } catch (\KaririCode\AsyncPrimitives\Exception\TimeoutException $e) {
                $caught = $e;
            }
        });
        $fiber->start();

        self::assertNotNull($caught);
        self::assertStringContainsString('not interrupted', $caught->getMessage());
        self::assertSame(1201, $caught->getCode());
        self::assertTrue($caught->operationCompleted);
    }
}
