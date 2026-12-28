<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use KaririCode\AsyncPrimitives\Core\Retry\BackoffRetryPolicy;
use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use KaririCode\AsyncPrimitives\Exception\RetryFailedException;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Contract\Resilience\RetryPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What the retry loop hands back (ADR-004): the failure as thrown when it is
 * not worth retrying, RetryFailedException when retriable failures use up
 * the budget.
 */
#[CoversClass(RetryExecutor::class)]
#[CoversClass(BackoffRetryPolicy::class)]
#[CoversClass(RetryConfiguration::class)]
#[CoversClass(RetryFailedException::class)]
final class RetryOutcomeTest extends TestCase
{
    #[Group('fail-closed')]
    #[Test]
    public function retriableFailuresThatOutlastTheBudgetEndInRetryFailed(): void
    {
        $calls = 0;
        $last = null;

        try {
            (new RetryExecutor(new FixedBackoff(0)))->execute(static function () use (&$calls, &$last): never {
                ++$calls;
                $last = new \RuntimeException('attempt ' . $calls);

                throw $last;
            }, maxAttempts: 3);
            self::fail('every attempt failed');
        } catch (RetryFailedException $e) {
            self::assertSame(3, $calls);
            self::assertSame(3, $e->attempts);
            self::assertSame($last, $e->getPrevious());
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function aFailureThatIsNotRetriableAfterRetriesPropagatesAsThrown(): void
    {
        $calls = 0;
        $invalid = InvalidConfigurationException::invalidValue('region', 'must be a known region');

        try {
            (new RetryExecutor(new FixedBackoff(0)))->execute(static function () use (&$calls, $invalid): never {
                ++$calls;

                throw $calls === 1 ? new \RuntimeException('connection reset') : $invalid;
            }, maxAttempts: 5);
            self::fail('the second failure is not retriable');
        } catch (InvalidConfigurationException $e) {
            self::assertSame($invalid, $e, 'its Configuration family survives the retry loop');
            self::assertSame(2, $calls);
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function aBudgetBelowOneCallNamesItsFloor(): void
    {
        try {
            new RetryConfiguration(new FixedBackoff(0), maxAttempts: 0);
            self::fail('expected a refusal');
        } catch (InvalidConfigurationException $refused) {
            self::assertSame(['maxAttempts', 1], [$refused->field, $refused->minimum]);
        }
    }

    #[Test]
    public function aSingleAttemptBudgetRethrowsEvenARetriableFailure(): void
    {
        $failure = new \RuntimeException('timeout');

        try {
            (new RetryExecutor(new FixedBackoff(0)))->execute(static fn(): never => throw $failure, maxAttempts: 1);
        } catch (\RuntimeException $e) {
            self::assertSame($failure, $e, 'nothing was retried, so there is nothing to summarise');
        }
    }

    #[Test]
    public function aNegativeDelayFromAForeignPolicyIsTreatedAsNoWait(): void
    {
        $policy = new class implements RetryPolicy {
            public function shouldRetry(\Throwable $error, int $attempt): bool
            {
                return $attempt < 2;
            }

            public function delayMilliseconds(\Throwable $error, int $attempt): int
            {
                return -5_000;
            }
        };
        $calls = 0;

        $result = RetryExecutor::run(static function () use (&$calls): string {
            if (++$calls === 1) {
                throw new \RuntimeException('once');
            }

            return 'second call';
        }, $policy);

        self::assertSame('second call', $result);
    }

    #[Test]
    public function theExecutorPassesItsPredicateToEveryRun(): void
    {
        $seen = [];
        $executor = new RetryExecutor(new FixedBackoff(0), static function (\Throwable $e) use (&$seen): bool {
            $seen[] = $e->getMessage();

            return true;
        });
        $calls = 0;

        $executor->execute(static function () use (&$calls): string {
            if (++$calls < 3) {
                throw new \RuntimeException('failure ' . $calls);
            }

            return 'ok';
        });

        self::assertContains('failure 1', $seen);
        self::assertContains('failure 2', $seen);
    }

    #[Test]
    public function theFamilyDecidesBeforeThePhpBaseClass(): void
    {
        $runtimeLogic = new class ('store unavailable') extends \LogicException implements Runtime {};
        $validationRuntime = new class ('bad input') extends \RuntimeException implements Validation {};

        self::assertTrue(RetryConfiguration::isTransient($runtimeLogic), 'a Runtime failure is retried whatever it extends');
        self::assertFalse(RetryConfiguration::isTransient($validationRuntime), 'a Validation failure is not, whatever it extends');
    }

    #[Test]
    public function theLoopWaitsTheDelayBetweenAttempts(): void
    {
        $calls = 0;
        $started = hrtime(true);

        RetryExecutor::run(static function () use (&$calls): string {
            if (++$calls === 1) {
                throw new \RuntimeException('once');
            }

            return 'ok';
        }, new BackoffRetryPolicy(new RetryConfiguration(new FixedBackoff(50))));

        self::assertGreaterThanOrEqual(0.05, (hrtime(true) - $started) / 1e9);
    }

    #[Test]
    public function thePolicyNeverAsksForANegativeWait(): void
    {
        $negative = new class implements BackoffStrategy {
            public int $maxDelayMs = 0;

            public int $baseDelayMs = 0;

            public function calculateDelay(int $attempt): int
            {
                return -5;
            }

            public function hasJitter(): bool
            {
                return false;
            }
        };
        $error = new \RuntimeException('down');

        self::assertSame(0, (new BackoffRetryPolicy(new RetryConfiguration($negative)))->delayMilliseconds($error, 1));
        self::assertSame(0, (new BackoffRetryPolicy(new RetryConfiguration(new FixedBackoff(0))))->delayMilliseconds($error, 1), 'no wait means 0, not 1 ms');
    }

    #[Group('fail-closed')]
    #[Test]
    public function anEngineErrorIsNeverRetriedByDefault(): void
    {
        $calls = 0;

        try {
            (new RetryExecutor(new FixedBackoff(0)))->execute(static function () use (&$calls): never {
                ++$calls;

                throw new \TypeError('wrong argument');
            });
        } catch (\TypeError) {
        }

        self::assertSame(1, $calls);
    }
}
