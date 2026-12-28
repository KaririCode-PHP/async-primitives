<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Pool;

use KaririCode\AsyncPrimitives\Contract\HealthChecker;
use KaririCode\AsyncPrimitives\Contract\PoolableResource;
use KaririCode\AsyncPrimitives\Core\Pool\DefaultHealthChecker;
use KaririCode\AsyncPrimitives\Core\Pool\GenericPool;
use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
use KaririCode\AsyncPrimitives\Core\Pool\PoolStatistics;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use KaririCode\AsyncPrimitives\Exception\PoolExhaustedException;
use KaririCode\AsyncPrimitives\Tests\Fixture\FakeResource;
use KaririCode\AsyncPrimitives\Tests\Fixture\ManualClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The lending rules of ADR-010: reset on release, loans tracked by identity,
 * idle eviction on the injected clock.
 */
#[CoversClass(GenericPool::class)]
#[CoversClass(PoolConfiguration::class)]
#[CoversClass(PoolStatistics::class)]
#[CoversClass(DefaultHealthChecker::class)]
#[CoversClass(PoolExhaustedException::class)]
#[CoversClass(InvalidConfigurationException::class)]
final class GenericPoolLendingTest extends TestCase
{
    private int $created = 0;

    #[Test]
    public function aReleasedResourceIsResetAtOnceNotWhenItIsLentAgain(): void
    {
        $pool = $this->pool();
        $resource = $pool->acquire();

        $pool->release($resource);

        self::assertSame(1, $resource->resetCount(), 'the borrower\'s state is cleared before the resource waits idle');
        self::assertSame($resource, $pool->acquire());
        self::assertSame(1, $resource->resetCount(), 'lending it again does not reset it twice');
    }

    #[Group('fail-closed')]
    #[Test]
    public function aResourceWhoseResetFailsIsClosedInsteadOfKept(): void
    {
        $pool = $this->pool();
        $resource = $pool->acquire();
        $resource->failResetWith(new \RuntimeException('rollback failed'));

        $pool->release($resource);

        self::assertTrue($resource->isClosed());
        self::assertSame(0, $pool->size);
        self::assertSame([1, 1], [$pool->statistics->totalReleases, $pool->statistics->totalDestroyed]);
        self::assertNotSame($resource, $pool->acquire());
    }

    #[Group('fail-closed')]
    #[Test]
    public function aSecondReleaseCannotLendOneResourceToTwoBorrowers(): void
    {
        $pool = $this->pool();
        $resource = $pool->acquire();

        $pool->release($resource);
        $pool->release($resource);

        self::assertSame(1, $pool->idleCount);
        self::assertSame(1, $pool->statistics->totalReleases);
        self::assertNotSame($pool->acquire(), $pool->acquire());
    }

    #[Group('fail-closed')]
    #[Test]
    public function aResourceThatIsNotOnLoanIsIgnoredByReleaseAndDestroy(): void
    {
        $pool = $this->pool();
        $foreign = new FakeResource('foreign');

        $pool->release($foreign);
        $pool->destroy($foreign);

        self::assertSame(0, $pool->size);
        self::assertFalse($foreign->isClosed(), 'another owner\'s resource is not closed');
        self::assertSame(0, $foreign->resetCount());
        self::assertSame([0, 0], [$pool->statistics->totalReleases, $pool->statistics->totalDestroyed]);
    }

    #[Test]
    public function loansAreTrackedByIdentityNotById(): void
    {
        $pool = new GenericPool(static fn(): FakeResource => new FakeResource('same-id'), new PoolConfiguration(maxSize: 2));

        $first = $pool->acquire();
        $second = $pool->acquire();
        $pool->release($first);

        self::assertSame(1, $pool->activeCount, 'releasing one does not release the other');
        self::assertSame(1, $pool->idleCount);
        $pool->destroy($second);
        self::assertTrue($second->isClosed());
        self::assertFalse($first->isClosed());
    }

    #[Group('fail-closed')]
    #[Test]
    public function aResourceIdleLongerThanTheLimitIsClosedInsteadOfLent(): void
    {
        $clock = new ManualClock();
        $pool = $this->pool(new PoolConfiguration(maxIdleTimeSec: 300), $clock);
        $stale = $pool->acquire();
        $pool->release($stale);

        $clock->advance(300.5);
        $fresh = $pool->acquire();

        self::assertNotSame($stale, $fresh);
        self::assertTrue($stale->isClosed());
        self::assertSame(1, $pool->statistics->idleEvictions);
        self::assertSame(0, $pool->statistics->healthCheckFailures);
    }

    #[Test]
    public function aResourceIdleUpToTheLimitIsStillLent(): void
    {
        $clock = new ManualClock();
        $pool = $this->pool(new PoolConfiguration(maxIdleTimeSec: 300), $clock);
        $resource = $pool->acquire();
        $pool->release($resource);

        $clock->advance(300.0);

        self::assertSame($resource, $pool->acquire());
        self::assertSame(0, $pool->statistics->idleEvictions);
    }

    #[Test]
    public function aZeroIdleLimitKeepsIdleResourcesForever(): void
    {
        $clock = new ManualClock();
        $pool = $this->pool(new PoolConfiguration(maxIdleTimeSec: 0), $clock);
        $resource = $pool->acquire();
        $pool->release($resource);

        $clock->advance(86_400.0 * 365);

        self::assertSame($resource, $pool->acquire());
    }

    #[Test]
    public function warmedUpResourcesAgeFromTheirCreation(): void
    {
        $clock = new ManualClock();
        $pool = $this->pool(new PoolConfiguration(minSize: 2, maxIdleTimeSec: 60, warmupOnCreate: true), $clock);

        $clock->advance(61.0);
        $pool->acquire();

        self::assertSame(2, $pool->statistics->idleEvictions);
        self::assertSame(3, $pool->statistics->totalCreated);
        self::assertSame(1, $pool->size);
    }

    #[Test]
    public function theHealthCheckRunsOnlyWhenConfigured(): void
    {
        $checker = new class implements HealthChecker {
            public int $calls = 0;

            public function check(PoolableResource $resource): bool
            {
                ++$this->calls;

                return false;
            }
        };
        $pool = new GenericPool($this->factory(...), new PoolConfiguration(healthCheckOnAcquire: false), $checker);
        $resource = $pool->acquire();
        $pool->release($resource);

        self::assertSame($resource, $pool->acquire());
        self::assertSame(0, $checker->calls);
    }

    #[Group('fail-closed')]
    #[Test]
    public function theGivenHealthCheckerDecides(): void
    {
        $checker = new class implements HealthChecker {
            public function check(PoolableResource $resource): bool
            {
                return false; // the resource itself would say it is healthy
            }
        };
        $pool = new GenericPool($this->factory(...), new PoolConfiguration(), $checker, new ManualClock());
        $resource = $pool->acquire();
        $pool->release($resource);

        self::assertNotSame($resource, $pool->acquire());
        self::assertSame(1, $pool->statistics->healthCheckFailures);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aCheckThatThrowsCountsAsUnhealthy(): void
    {
        $pool = $this->pool();
        $resource = $pool->acquire();
        $resource->failHealthCheckWith(new \RuntimeException('connection reset'));
        $pool->release($resource);

        self::assertNotSame($resource, $pool->acquire());
        self::assertTrue($resource->isClosed());
        self::assertSame(1, $pool->statistics->healthCheckFailures);
    }

    #[Test]
    public function aCloseThatThrowsStillDiscardsTheResource(): void
    {
        $pool = $this->pool();
        $resource = $pool->acquire();
        $resource->failCloseWith(new \RuntimeException('socket already gone'));

        $pool->destroy($resource);

        self::assertSame(0, $pool->size);
        self::assertSame(1, $pool->statistics->totalDestroyed);
    }

    #[Test]
    public function closeDiscardsIdleAndLentResources(): void
    {
        $pool = $this->pool(new PoolConfiguration(maxSize: 3));
        $lent = $pool->acquire();
        $idle = $pool->acquire();
        $pool->release($idle);

        $pool->close();

        self::assertTrue($lent->isClosed());
        self::assertTrue($idle->isClosed());
        self::assertSame([0, 0, 0], [$pool->size, $pool->activeCount, $pool->idleCount]);
    }

    #[Group('fail-closed')]
    #[Test]
    public function exhaustionReportsHowFullThePoolWas(): void
    {
        $pool = $this->pool(new PoolConfiguration(minSize: 0, maxSize: 1));
        $pool->acquire();

        try {
            $pool->acquire();
            self::fail('the pool is exhausted');
        } catch (PoolExhaustedException $e) {
            self::assertSame([1, 1], [$e->maxSize, $e->activeCount]);
        }

        self::assertSame(1, $pool->statistics->exhaustionEvents);
        self::assertSame(0.5, $pool->statistics->successRate);
    }

    #[Test]
    public function aFactoryThatThrowsCreatesNothingAndLeavesItsRoom(): void
    {
        $down = true;
        $pool = new GenericPool(function () use (&$down): FakeResource {
            return $down ? throw new \RuntimeException('connection refused') : $this->factory();
        }, new PoolConfiguration(minSize: 0, maxSize: 1));

        try {
            $pool->acquire();
            self::fail('the factory failed');
        } catch (\RuntimeException $failure) {
            self::assertSame('connection refused', $failure->getMessage(), 'the failure of the factory reaches the borrower');
        }

        self::assertSame([0, 0], [$pool->statistics->totalCreated, $pool->size]);

        $down = false;
        $pool->acquire();

        self::assertSame([1, 1], [$pool->statistics->totalCreated, $pool->size]);
    }

    #[Test]
    public function aPoolWithNoAcquisitionsHasAFullSuccessRate(): void
    {
        self::assertSame(1.0, (new PoolStatistics())->successRate);
    }

    /**
     * @return iterable<string, array{\Closure(): PoolConfiguration, string, ?int, ?string}>
     */
    public static function brokenSizes(): iterable
    {
        yield 'negative minimum' => [static fn(): PoolConfiguration => new PoolConfiguration(minSize: -1), 'minSize', 0, null];
        yield 'no room at all' => [static fn(): PoolConfiguration => new PoolConfiguration(minSize: 0, maxSize: 0), 'maxSize', 1, null];
        yield 'minimum above maximum' => [static fn(): PoolConfiguration => new PoolConfiguration(minSize: 3, maxSize: 2), 'minSize', null, 'maxSize'];
    }

    /** @param \Closure(): PoolConfiguration $build */
    #[DataProvider('brokenSizes')]
    #[Group('fail-closed')]
    #[Test]
    public function aBrokenSizeNamesItsRuleAsData(\Closure $build, string $field, ?int $minimum, ?string $other): void
    {
        try {
            $build();
            self::fail('expected a refusal');
        } catch (InvalidConfigurationException $refused) {
            self::assertSame([$field, $minimum, $other], [$refused->field, $refused->minimum, $refused->other]);
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function theIdleLimitCannotBeNegative(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"maxIdleTimeSec" must be >= 0.');

        new PoolConfiguration(maxIdleTimeSec: -1);
    }

    /** @return GenericPool<FakeResource> */
    private function pool(?PoolConfiguration $config = null, ?ManualClock $clock = null): GenericPool
    {
        return new GenericPool($this->factory(...), $config ?? new PoolConfiguration(), null, $clock ?? new ManualClock());
    }

    private function factory(): FakeResource
    {
        return new FakeResource('r-' . ++$this->created);
    }
}
