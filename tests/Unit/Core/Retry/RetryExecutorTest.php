<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Retry;

use KaririCode\AsyncPrimitives\Core\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;
use KaririCode\AsyncPrimitives\Exception\RetryFailedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RetryExecutor::class)]
#[CoversClass(RetryFailedException::class)]
#[CoversClass(RetryConfiguration::class)]
final class RetryExecutorTest extends TestCase
{
    #[Test]
    public function successfulOperationReturnsResult(): void
    {
        $executor = new RetryExecutor(new FixedBackoff(1));

        $result = $executor->execute(fn() => 42);

        self::assertSame(42, $result);
    }

    #[Test]
    public function retriesOnTransientFailure(): void
    {
        $executor = new RetryExecutor(new FixedBackoff(1));
        $attempts = 0;

        $result = $executor->execute(function () use (&$attempts) {
            ++$attempts;
            if ($attempts < 3) {
                throw new \RuntimeException('transient');
            }

            return 'ok';
        }, maxAttempts: 5);

        self::assertSame('ok', $result);
        self::assertSame(3, $attempts);
    }

    #[Test]
    public function throwsRetryFailedAfterMaxAttempts(): void
    {
        $executor = new RetryExecutor(new FixedBackoff(1));

        $this->expectException(RetryFailedException::class);

        $executor->execute(
            fn() => throw new \RuntimeException('always fails'),
            maxAttempts: 3,
        );
    }

    #[Test]
    public function retryFailedExceptionContainsAttemptCount(): void
    {
        $executor = new RetryExecutor(new FixedBackoff(1));

        try {
            $executor->execute(
                fn() => throw new \RuntimeException('fail'),
                maxAttempts: 4,
            );
            self::fail('Expected RetryFailedException');
        } catch (RetryFailedException $e) {
            self::assertSame(4, $e->attempts);
            self::assertInstanceOf(\RuntimeException::class, $e->getPrevious());
        }
    }

    #[Test]
    public function nonRetriableExceptionStopsImmediately(): void
    {
        $executor = new RetryExecutor(
            backoff: new FixedBackoff(1),
            isRetriable: fn(\Throwable $e) => $e->getCode() === 503,
        );
        $attempts = 0;
        $failure = new \RuntimeException('not retriable', 400);

        try {
            $executor->execute(function () use (&$attempts, $failure) {
                ++$attempts;
                throw $failure;
            }, maxAttempts: 5);
            self::fail('the failure propagates');
        } catch (\RuntimeException $e) {
            // Not wrapped: a failure the policy never retries keeps its type and family
            self::assertSame($failure, $e);
        }

        self::assertSame(1, $attempts);
    }

    #[Test]
    public function fromConfigurationCreatesExecutor(): void
    {
        $config = new RetryConfiguration(
            backoff: new ExponentialBackoff(baseDelayMs: 1, jitterFactor: 0.0),
            maxAttempts: 2,
        );

        $executor = RetryExecutor::fromConfiguration($config);
        $result = $executor->execute(fn() => 'configured');

        self::assertSame('configured', $result);
    }

    #[Test]
    public function theDefaultClassificationRetriesForeignExceptionsButNotLogicErrors(): void
    {
        $config = new RetryConfiguration(
            backoff: new FixedBackoff(1),
        );

        self::assertTrue($config->shouldRetry(new \RuntimeException()));
        self::assertTrue($config->shouldRetry(new \Exception()));
        self::assertFalse($config->shouldRetry(new \InvalidArgumentException()), 'a LogicException fails the same way again');
        self::assertFalse($config->shouldRetry(new \TypeError()), 'an engine Error is a bug, not a transient fault');
    }

    #[RequiresFunction('posix_kill')]
    #[Test]
    public function aHandledSignalDoesNotShortenTheWait(): void
    {
        $signals = 0;
        $previousAsync = pcntl_async_signals(true);
        pcntl_signal(\SIGUSR1, static function () use (&$signals): void {
            ++$signals;
        });
        exec(\sprintf('(sleep 0.05; kill -USR1 %1$d; sleep 0.05; kill -USR1 %1$d) > /dev/null 2>&1 &', getmypid()));
        $attempts = 0;
        $started = hrtime(true);

        try {
            (new RetryExecutor(new FixedBackoff(400)))->execute(static function () use (&$attempts): int {
                return ++$attempts > 1 ? $attempts : throw new \RuntimeException('transient');
            });
        } finally {
            pcntl_signal(\SIGUSR1, \SIG_DFL);
            pcntl_async_signals($previousAsync);
        }

        self::assertSame([2, 2], [$attempts, $signals]);
        self::assertGreaterThanOrEqual(0.4, (hrtime(true) - $started) / 1e9);
    }
}
