<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit;

use KaririCode\AsyncPrimitives\Core\Monitor\LatencyTracker;
use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
use KaririCode\AsyncPrimitives\Core\Process\GracefulShutdown;
use KaririCode\AsyncPrimitives\Core\Process\WorkerRunner;
use KaririCode\AsyncPrimitives\Core\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\JitteredBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\LinearBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;
use KaririCode\AsyncPrimitives\Tests\Fixture\RecordingRuntime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The defaults the README and the docblocks promise, so a changed default
 * is a deliberate, visible change.
 */
#[CoversClass(ExponentialBackoff::class)]
#[CoversClass(LinearBackoff::class)]
#[CoversClass(FixedBackoff::class)]
#[CoversClass(JitteredBackoff::class)]
#[CoversClass(RetryConfiguration::class)]
#[CoversClass(RetryExecutor::class)]
#[CoversClass(PoolConfiguration::class)]
#[CoversClass(LatencyTracker::class)]
#[CoversClass(WorkerRunner::class)]
final class DocumentedDefaultsTest extends TestCase
{
    #[Test]
    public function backoffDefaults(): void
    {
        $exponential = new ExponentialBackoff(jitterFactor: 0.0);
        $linear = new LinearBackoff();
        $fixed = new FixedBackoff();
        $jittered = new JitteredBackoff();

        self::assertSame([100, 30_000], [$exponential->baseDelayMs, $exponential->maxDelayMs]);
        self::assertSame([100, 200, 400], [$exponential->calculateDelay(1), $exponential->calculateDelay(2), $exponential->calculateDelay(3)]);
        self::assertTrue((new ExponentialBackoff())->hasJitter(), 'jitter is on by default');
        self::assertSame([100, 10_000], [$linear->baseDelayMs, $linear->maxDelayMs]);
        self::assertSame([1_000, 1_000, 1_000], [$fixed->baseDelayMs, $fixed->maxDelayMs, $fixed->calculateDelay(9)]);
        self::assertSame([100, 30_000], [$jittered->baseDelayMs, $jittered->maxDelayMs]);
    }

    #[Test]
    public function retryDefaultsAllowThreeCalls(): void
    {
        self::assertSame(3, (new RetryConfiguration(new FixedBackoff(0)))->maxAttempts);

        $calls = 0;
        try {
            (new RetryExecutor(new FixedBackoff(0)))->execute(static function () use (&$calls): never {
                ++$calls;

                throw new \RuntimeException('down');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame(3, $calls);
    }

    #[Test]
    public function poolDefaults(): void
    {
        $config = new PoolConfiguration();

        self::assertSame(
            [2, 10, 300, true, false],
            [$config->minSize, $config->maxSize, $config->maxIdleTimeSec, $config->healthCheckOnAcquire, $config->warmupOnCreate],
        );
    }

    #[Test]
    public function aLatencyTrackerKeepsTheLast1024ObservationsByDefault(): void
    {
        $tracker = new LatencyTracker();

        for ($duration = 1; $duration <= 1_025; ++$duration) {
            $tracker->record((float) $duration);
        }

        self::assertSame(2.0, $tracker->percentile(0.0), 'the first observation left the window');
        self::assertSame(1_025.0, $tracker->percentile(100.0));
    }

    #[Test]
    public function aWorkerPausesOneHundredMillisecondsWithNoIterationLimitByDefault(): void
    {
        $runtime = new RecordingRuntime();
        $runner = new WorkerRunner(runtime: $runtime, shutdown: new GracefulShutdown(null));

        $runner->run(static fn(int $iteration): bool => $iteration < 5);

        self::assertSame(5, $runner->iterations, 'no default limit stops it first');
        self::assertSame([100, 100, 100, 100], $runtime->sleeps, 'the given runtime pauses between ticks, not after the last');
    }

    #[Test]
    public function aWorkerMayRunWithoutPausing(): void
    {
        $runtime = new RecordingRuntime();
        $runner = new WorkerRunner(sleepMs: 0, maxIterations: 2, runtime: $runtime, shutdown: new GracefulShutdown(null));

        $runner->run(static fn(): bool => true);

        self::assertSame([0], $runtime->sleeps);
    }
}
