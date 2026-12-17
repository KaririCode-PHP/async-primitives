<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Integration;

use KaririCode\AsyncPrimitives\Core\Process\WorkerRunner;
use KaririCode\AsyncPrimitives\Core\Promise\PromiseRetry;
use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutConfiguration;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use KaririCode\AsyncPrimitives\Exception\RetryFailedException;
use KaririCode\AsyncPrimitives\Exception\TimeoutException;
use KaririCode\AsyncPrimitives\Integration\ArfaBridge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Time limits through the composed entry points: the bridge applies the
 * limit it was configured with, a per-call limit overrides it, and the
 * retry helpers count a late attempt as a failure.
 */
#[CoversClass(ArfaBridge::class)]
#[CoversClass(PromiseRetry::class)]
#[CoversClass(WorkerRunner::class)]
final class ArfaBridgeTimeoutTest extends TestCase
{
    #[Test]
    public function theConfiguredLimitAppliesWhenTheCallGivesNone(): void
    {
        $bridge = new ArfaBridge(new RetryConfiguration(new FixedBackoff(0), maxAttempts: 1), new TimeoutConfiguration(0.001, 'slow report'));

        $caught = $this->inFiber(static fn(): string => $bridge->execute('report', static function (): string {
            usleep(20_000);

            return 'late';
        }));

        self::assertInstanceOf(TimeoutException::class, $caught);
        self::assertSame('slow report', $caught->operation);
        self::assertStringNotContainsString('slow report', $caught->getMessage(), 'the name is data, not text (ADR-013)');
        self::assertSame(1, $bridge->metrics->snapshot()->counters['report.failure'] ?? 0);
    }

    #[Test]
    public function withoutAConfiguredLimitNothingIsTimed(): void
    {
        $bridge = new ArfaBridge(new RetryConfiguration(new FixedBackoff(0)));

        $result = $this->inFiber(static fn(): string => $bridge->execute('report', static function (): string {
            usleep(20_000);

            return 'done';
        }));

        self::assertSame('done', $result);
    }

    #[Test]
    public function aPerCallLimitOverridesTheConfiguredOne(): void
    {
        $bridge = new ArfaBridge(new RetryConfiguration(new FixedBackoff(0), maxAttempts: 1), new TimeoutConfiguration(60.0, 'nightly export'));

        $caught = $this->inFiber(static fn(): string => $bridge->execute('report', static function (): string {
            usleep(20_000);

            return 'late';
        }, timeoutSec: 0.001));

        self::assertInstanceOf(TimeoutException::class, $caught);
        self::assertSame(0.001, $caught->limitSeconds);
        self::assertSame('nightly export', $caught->operation, 'the configured executor, with its operation name');
    }

    #[Test]
    public function aPerCallLimitWorksWithoutAConfiguredOne(): void
    {
        $bridge = new ArfaBridge(new RetryConfiguration(new FixedBackoff(0), maxAttempts: 1));

        $caught = $this->inFiber(static fn(): string => $bridge->execute('report', static function (): string {
            usleep(20_000);

            return 'late';
        }, timeoutSec: 0.001));

        self::assertInstanceOf(TimeoutException::class, $caught);
    }

    #[Test]
    public function anAttemptBudgetGivenPerCallKeepsTheConfiguredClassification(): void
    {
        $bridge = new ArfaBridge(new RetryConfiguration(new FixedBackoff(0), maxAttempts: 5, isRetriable: static fn(\Throwable $e): bool => $e->getCode() === 503));
        $calls = 0;

        try {
            $bridge->execute('call', static function () use (&$calls): never {
                ++$calls;

                throw new \RuntimeException('unavailable', 503);
            }, maxAttempts: 2);
        } catch (RetryFailedException $e) {
            self::assertSame(2, $e->attempts);
        }

        self::assertSame(2, $calls);

        $calls = 0;
        try {
            $bridge->execute('call', static function () use (&$calls): never {
                ++$calls;

                throw new \RuntimeException('bad request', 400);
            }, maxAttempts: 4);
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
        }

        self::assertSame(1, $calls, 'the predicate given at construction still decides');
    }

    #[Test]
    public function promiseRetryCountsALateAttemptAsAFailureAndRetriesIt(): void
    {
        $calls = 0;
        $slow = static function () use (&$calls): string {
            ++$calls;
            usleep(20_000);

            return 'late';
        };

        $caught = $this->inFiber(static fn(): string => PromiseRetry::execute($slow, new RetryConfiguration(new FixedBackoff(0), maxAttempts: 2), timeoutSec: 0.001));

        self::assertInstanceOf(RetryFailedException::class, $caught);
        self::assertInstanceOf(TimeoutException::class, $caught->getPrevious());
        self::assertSame(2, $calls);
    }

    #[Test]
    public function promiseRetryWithALimitReturnsAResultInTime(): void
    {
        self::assertSame('fast', PromiseRetry::execute(static fn(): string => 'fast', timeoutSec: 5.0));
    }

    #[Test]
    public function aWorkerCannotPauseOrStopANegativeAmount(): void
    {
        foreach ([['sleepMs' => -1], ['maxIterations' => -1]] as $arguments) {
            try {
                new WorkerRunner(...$arguments);
                self::fail('refused');
            } catch (InvalidConfigurationException $e) {
                self::assertStringContainsString('must be >= 0', $e->getMessage());
            }
        }
    }

    /**
     * Runs $call inside a fiber, where a time limit is reported after the
     * fact instead of armed with SIGALRM, so the test does not wait seconds.
     *
     * @param \Closure(): string $call
     */
    private function inFiber(\Closure $call): string|\Throwable
    {
        $outcome = null;
        $fiber = new \Fiber(static function () use ($call, &$outcome): void {
            try {
                $outcome = $call();
            } catch (\Throwable $e) {
                $outcome = $e;
            }
        });
        $fiber->start();

        self::assertNotNull($outcome);

        return $outcome;
    }
}
