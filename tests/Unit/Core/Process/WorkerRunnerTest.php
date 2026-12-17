<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Process;

use KaririCode\AsyncPrimitives\Core\EventLoop\NativeRuntime;
use KaririCode\AsyncPrimitives\Core\Process\GracefulShutdown;
use KaririCode\AsyncPrimitives\Core\Process\WorkerRunner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WorkerRunner::class)]
#[CoversClass(GracefulShutdown::class)]
final class WorkerRunnerTest extends TestCase
{
    public function testRunExecutesUntilMaxIterations(): void
    {
        $runner = new WorkerRunner(
            sleepMs: 1,
            maxIterations: 5,
            runtime: new NativeRuntime(),
            shutdown: new GracefulShutdown(null),
        );

        $ticks = [];
        $runner->run(function (int $iteration) use (&$ticks): bool {
            $ticks[] = $iteration;

            return true;
        });

        self::assertSame([1, 2, 3, 4, 5], $ticks);
        self::assertSame(5, $runner->iterations);
    }

    public function testRunStopsWhenCallbackReturnsFalse(): void
    {
        $runner = new WorkerRunner(
            sleepMs: 1,
            maxIterations: 100,
            runtime: new NativeRuntime(),
            shutdown: new GracefulShutdown(null),
        );

        $runner->run(fn(int $i): bool => $i < 3);

        self::assertSame(3, $runner->iterations);
    }

    public function testRunStopsOnShutdownRequest(): void
    {
        $shutdown = new GracefulShutdown(null);

        $runner = new WorkerRunner(
            sleepMs: 1,
            maxIterations: 0,
            runtime: new NativeRuntime(),
            shutdown: $shutdown,
        );

        $runner->run(function (int $i) use ($shutdown): bool {
            if ($i >= 3) {
                $shutdown->requestShutdown();
            }

            return true;
        });

        self::assertSame(3, $runner->iterations);
    }

    public function testRequestShutdownStopsLoop(): void
    {
        $runner = new WorkerRunner(
            sleepMs: 1,
            maxIterations: 0,
            runtime: new NativeRuntime(),
            shutdown: new GracefulShutdown(null),
        );

        $runner->run(function (int $i) use ($runner): bool {
            if ($i >= 2) {
                $runner->requestShutdown();
            }

            return true;
        });

        self::assertSame(2, $runner->iterations);
    }

    public function testThroughputIsRecorded(): void
    {
        $runner = new WorkerRunner(
            sleepMs: 1,
            maxIterations: 10,
            runtime: new NativeRuntime(),
            shutdown: new GracefulShutdown(null),
        );

        $runner->run(fn(): bool => true);

        self::assertSame(10, $runner->throughput->totalInWindow());
    }

    public function testGracefulShutdownDefaultNotRequested(): void
    {
        $shutdown = new GracefulShutdown(null);

        self::assertFalse($shutdown->isShutdownRequested());
    }

    public function testGracefulShutdownProgrammaticRequest(): void
    {
        $shutdown = new GracefulShutdown(null);
        $shutdown->requestShutdown();

        self::assertTrue($shutdown->isShutdownRequested());
    }
}
