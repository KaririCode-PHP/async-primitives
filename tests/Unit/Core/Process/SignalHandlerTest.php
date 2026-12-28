<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Process;

use KaririCode\AsyncPrimitives\Core\Process\GracefulShutdown;
use KaririCode\AsyncPrimitives\Core\Process\SignalHandler;
use KaririCode\AsyncPrimitives\Exception\ProcessSignalException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SignalHandler::class)]
#[CoversClass(GracefulShutdown::class)]
#[CoversClass(ProcessSignalException::class)]
#[RequiresFunction('pcntl_signal')]
#[RequiresFunction('posix_kill')]
final class SignalHandlerTest extends TestCase
{
    protected function tearDown(): void
    {
        pcntl_signal(\SIGUSR1, \SIG_DFL);
        pcntl_signal(\SIGUSR2, \SIG_DFL);
    }

    #[Test]
    public function everyListenerOfASignalRunsInRegistrationOrder(): void
    {
        $calls = [];
        (new SignalHandler())
            ->on(\SIGUSR1, static function (int $signal) use (&$calls): void {
                $calls[] = ['first', $signal];
            })
            ->on(\SIGUSR1, static function (int $signal) use (&$calls): void {
                $calls[] = ['second', $signal];
            });

        posix_kill(posix_getpid(), \SIGUSR1);
        pcntl_signal_dispatch();

        self::assertSame([['first', \SIGUSR1], ['second', \SIGUSR1]], $calls);
        self::assertTrue(pcntl_async_signals(), 'delivery is asynchronous once a listener is installed');
    }

    #[Test]
    public function listenersOfOtherSignalsDoNotRun(): void
    {
        $calls = [];
        (new SignalHandler())
            ->on(\SIGUSR1, static function () use (&$calls): void {
                $calls[] = 'usr1';
            })
            ->on(\SIGUSR2, static function () use (&$calls): void {
                $calls[] = 'usr2';
            });

        posix_kill(posix_getpid(), \SIGUSR2);
        pcntl_signal_dispatch();

        self::assertSame(['usr2'], $calls);
    }

    #[Group('fail-closed')]
    #[Test]
    public function sigkillAndSigstopAreRefusedBeforePhpWouldEndTheProcess(): void
    {
        foreach ([\SIGKILL, \SIGSTOP] as $signal) {
            try {
                (new SignalHandler())->on($signal, static function (int $signo): void {});
                self::fail('signal ' . $signal . ' cannot be caught');
            } catch (ProcessSignalException $e) {
                self::assertSame(1400, $e->getCode());
                self::assertStringContainsString('signal ' . $signal . ' could not be installed: SIGKILL and SIGSTOP cannot be caught.', $e->getMessage());
            }
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function aNumberOutsideThePlatformRangeIsRefused(): void
    {
        foreach ([0, 9999] as $signal) {
            try {
                (new SignalHandler())->on($signal, static function (int $signo): void {});
                self::fail($signal . ' is no signal');
            } catch (ProcessSignalException $e) {
                self::assertStringEndsWith('could not be installed: it is not a signal number on this platform.', $e->getMessage());
            }
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function aRefusedSignalRegistersNoListener(): void
    {
        $handler = new SignalHandler();

        try {
            $handler->on(\SIGKILL, static function (int $signo): void {});
        } catch (ProcessSignalException) {
        }

        $this->expectException(ProcessSignalException::class);
        $handler->on(\SIGKILL, static function (int $signo): void {});
    }

    #[Test]
    public function aTermSignalRaisesTheShutdownFlag(): void
    {
        $previous = pcntl_signal_get_handler(\SIGTERM);
        $shutdown = new GracefulShutdown();

        try {
            self::assertFalse($shutdown->isShutdownRequested());
            posix_kill(posix_getpid(), \SIGTERM);

            self::assertTrue($shutdown->isShutdownRequested());
        } finally {
            pcntl_signal(\SIGTERM, $previous);
        }
    }

    #[Test]
    public function pendingSignalsAreDispatchedBeforeTheFlagIsRead(): void
    {
        $previous = pcntl_signal_get_handler(\SIGTERM);
        $shutdown = new GracefulShutdown();
        $async = pcntl_async_signals(false);

        try {
            posix_kill(posix_getpid(), \SIGTERM); // pending: nothing dispatches it yet

            self::assertTrue($shutdown->isShutdownRequested());
        } finally {
            pcntl_async_signals($async);
            pcntl_signal(\SIGTERM, $previous);
        }
    }

    #[Test]
    public function anInterruptRaisesTheShutdownFlagToo(): void
    {
        $previous = pcntl_signal_get_handler(\SIGINT);
        $shutdown = new GracefulShutdown(new SignalHandler());

        try {
            posix_kill(posix_getpid(), \SIGINT);

            self::assertTrue($shutdown->isShutdownRequested());
        } finally {
            pcntl_signal(\SIGINT, $previous);
        }
    }
}
