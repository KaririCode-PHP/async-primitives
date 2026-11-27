<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Retry;

use KaririCode\AsyncPrimitives\Exception\RetryFailedException;
use KaririCode\AsyncPrimitives\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Retry\RetryExecutor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RetryExecutor::class)]
#[CoversClass(RetryFailedException::class)]
#[CoversClass(RetryConfiguration::class)]
final class RetryExecutorTest extends TestCase
{
    public function testSuccessfulOperationReturnsResult(): void
    {
        $executor = new RetryExecutor(new FixedBackoff(1));

        $result = $executor->execute(fn() => 42);

        self::assertSame(42, $result);
    }

    public function testRetriesOnTransientFailure(): void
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

    public function testThrowsRetryFailedAfterMaxAttempts(): void
    {
        $executor = new RetryExecutor(new FixedBackoff(1));

        $this->expectException(RetryFailedException::class);

        $executor->execute(
            fn() => throw new \RuntimeException('always fails'),
            maxAttempts: 3,
        );
    }

    public function testRetryFailedExceptionContainsAttemptCount(): void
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

    public function testNonRetriableExceptionStopsImmediately(): void
    {
        $executor = new RetryExecutor(
            backoff: new FixedBackoff(1),
            isRetriable: fn(\Throwable $e) => $e->getCode() === 503,
        );
        $attempts = 0;

        try {
            $executor->execute(function () use (&$attempts) {
                ++$attempts;
                throw new \RuntimeException('not retriable', 400);
            }, maxAttempts: 5);
        } catch (RetryFailedException $e) {
            // Must report actual attempts (1), not maxAttempts (5)
            self::assertSame(1, $e->attempts);
        }

        self::assertSame(1, $attempts);
    }

    public function testFromConfigurationCreatesExecutor(): void
    {
        $config = new RetryConfiguration(
            backoff: new ExponentialBackoff(baseDelayMs: 1, jitterFactor: 0.0),
            maxAttempts: 2,
        );

        $executor = RetryExecutor::fromConfiguration($config);
        $result = $executor->execute(fn() => 'configured');

        self::assertSame('configured', $result);
    }

    public function testRetryConfigurationDefaultRetriableReturnsTrueForAllExceptions(): void
    {
        $config = new RetryConfiguration(
            backoff: new FixedBackoff(1),
        );

        self::assertTrue($config->shouldRetry(new \RuntimeException()));
        self::assertTrue($config->shouldRetry(new \InvalidArgumentException()));
    }
}
