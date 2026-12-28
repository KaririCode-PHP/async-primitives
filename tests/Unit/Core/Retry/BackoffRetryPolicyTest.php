<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Retry;

use KaririCode\AsyncPrimitives\Core\Retry\BackoffRetryPolicy;
use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;
use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutExecutor;
use KaririCode\AsyncPrimitives\Exception\RetryFailedException;
use KaririCode\AsyncPrimitives\Exception\TimeoutException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ResourceExhausted;
use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Contract\Resilience\RetryPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BackoffRetryPolicy::class)]
#[CoversClass(RetryExecutor::class)]
#[CoversClass(RetryConfiguration::class)]
#[CoversClass(FixedBackoff::class)]
#[CoversClass(RetryFailedException::class)]
final class BackoffRetryPolicyTest extends TestCase
{
    #[Test]
    public function implementsTheContractPolicy(): void
    {
        self::assertInstanceOf(RetryPolicy::class, BackoffRetryPolicy::default());
    }

    #[Test]
    public function attemptCountsTheCallsAlreadyMade(): void
    {
        $policy = new BackoffRetryPolicy(new RetryConfiguration(new FixedBackoff(10), maxAttempts: 3));
        $error = new \RuntimeException('transient');

        self::assertTrue($policy->shouldRetry($error, 1));
        self::assertTrue($policy->shouldRetry($error, 2));
        self::assertFalse($policy->shouldRetry($error, 3), 'three calls made: the budget is spent');
    }

    #[Group('fail-closed')]
    #[Test]
    public function aNonRuntimeFamilyIsNeverRetried(): void
    {
        $policy = BackoffRetryPolicy::default();

        self::assertFalse($policy->shouldRetry(new class ('bad setting') extends \LogicException implements Configuration {}, 1));
    }

    #[RequiresFunction('pcntl_alarm')]
    #[Group('fail-closed')]
    #[Test]
    public function aVeryLongRetryAfterIsWaitedForInsteadOfRetriedAtOnce(): void
    {
        $calls = 0;

        try {
            (new TimeoutExecutor())->execute(static function () use (&$calls): void {
                RetryExecutor::run(static function () use (&$calls): int {
                    return ++$calls > 3 ? $calls : throw self::refusedFor(4_295);
                }, BackoffRetryPolicy::default());
            }, 1.0);
            self::fail('the wait is still running after a second');
        } catch (TimeoutException $interrupted) {
            self::assertSame(1200, $interrupted->getCode());
        }

        self::assertSame(1, $calls, 'the refusing service is not called again before its time');
    }

    #[Test]
    public function aRetryAfterBeyondTheIntegerRangeIsHeldAtTheLongestDelay(): void
    {
        $delay = BackoffRetryPolicy::default()->delayMilliseconds(self::refusedFor(\PHP_INT_MAX), 1);

        self::assertSame(intdiv(\PHP_INT_MAX, 1_000) * 1_000, $delay);
    }

    #[Test]
    public function theDelayComesFromTheBackoff(): void
    {
        $policy = new BackoffRetryPolicy(new RetryConfiguration(new FixedBackoff(250)));

        self::assertSame(250, $policy->delayMilliseconds(new \RuntimeException('x'), 1));
    }

    #[Test]
    public function aRejectionThatSaysWhenToComeBackStretchesTheDelay(): void
    {
        $policy = new BackoffRetryPolicy(new RetryConfiguration(new FixedBackoff(250)));
        $rejection = new class (2) extends \RuntimeException implements CallNotPermittedException {
            public function __construct(public readonly ?int $retryAfterSeconds)
            {
                parent::__construct('circuit open');
            }
        };

        self::assertTrue($policy->shouldRetry($rejection, 1), 'a breaker rejection is a Runtime failure');
        self::assertSame(2_000, $policy->delayMilliseconds($rejection, 1));
    }

    /** ADR-011: a rate limit says when to come back, like a breaker. */
    #[Test]
    public function aRateLimitedFailureStretchesTheDelayToItsOwn(): void
    {
        $policy = new BackoffRetryPolicy(new RetryConfiguration(new FixedBackoff(250)));
        $limited = new class ('quota') extends \RuntimeException implements ResourceExhausted {
            public ?int $retryAfterSeconds = 3;
        };
        $unknown = new class ('quota') extends \RuntimeException implements ResourceExhausted {
            public ?int $retryAfterSeconds = null;
        };

        self::assertTrue($policy->shouldRetry($limited, 1));
        self::assertSame(3_000, $policy->delayMilliseconds($limited, 1));
        self::assertSame(250, $policy->delayMilliseconds($unknown, 1), 'no delay of its own: the backoff alone');
    }

    #[Test]
    public function aDelayShorterThanTheBackoffDoesNotShortenIt(): void
    {
        $policy = new BackoffRetryPolicy(new RetryConfiguration(new FixedBackoff(5_000)));
        $limited = new class ('quota') extends \RuntimeException implements ResourceExhausted {
            public ?int $retryAfterSeconds = 1;
        };

        self::assertSame(5_000, $policy->delayMilliseconds($limited, 1));
    }

    #[Test]
    public function theExecutorRunsAnyContractPolicy(): void
    {
        $calls = 0;
        $policy = new class implements RetryPolicy {
            public function shouldRetry(\Throwable $error, int $attempt): bool
            {
                return $attempt < 2;
            }

            public function delayMilliseconds(\Throwable $error, int $attempt): int
            {
                return 0;
            }
        };

        try {
            RetryExecutor::run(static function () use (&$calls): never {
                ++$calls;

                throw new \RuntimeException('still failing');
            }, $policy);
        } catch (RetryFailedException $exception) {
            self::assertSame(2, $calls);
            self::assertSame('still failing', $exception->getPrevious()?->getMessage());
        }
    }

    private static function refusedFor(int $retryAfterSeconds): CallNotPermittedException
    {
        return new class ($retryAfterSeconds) extends \RuntimeException implements CallNotPermittedException {
            public function __construct(public readonly ?int $retryAfterSeconds)
            {
                parent::__construct('circuit open');
            }
        };
    }
}
