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

    public function testAReleasedResourceIsResetAtOnceNotWhenItIsLentAgain(): void
    {
        $pool = $this->pool();
        $resource = $pool->acquire();

        $pool->release($resource);

        self::assertSame(1, $resource->resetCount(), 'the borrower\'s state is cleared before the resource waits idle');
        self::assertSame($resource, $pool->acquire());
        self::assertSame(1, $resource->resetCount(), 'lending it again does not reset it twice');
    }

    public function testAResourceWhoseResetFailsIsClosedInsteadOfKept(): void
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

    public function testASecondReleaseCannotLendOneResourceToTwoBorrowers(): void
    {
        $pool = $this->pool();
        $resource = $pool->acquire();

        $pool->release($resource);
        $pool->release($resource);

        self::assertSame(1, $pool->idleCount);
        self::assertSame(1, $pool->statistics->totalReleases);
        self::assertNotSame($pool->acquire(), $pool->acquire());
    }

    public function testAResourceThatIsNotOnLoanIsIgnoredByReleaseAndDestroy(): void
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

    public function testLoansAreTrackedByIdentityNotById(): void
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

    public function testAResourceIdleLongerThanTheLimitIsClosedInsteadOfLent(): void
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

    public function testAResourceIdleUpToTheLimitIsStillLent(): void
    {
        $clock = new ManualClock();
        $pool = $this->pool(new PoolConfiguration(maxIdleTimeSec: 300), $clock);
        $resource = $pool->acquire();
        $pool->release($resource);

        $clock->advance(300.0);

        self::assertSame($resource, $pool->acquire());
        self::assertSame(0, $pool->statistics->idleEvictions);
    }

    public function testAZeroIdleLimitKeepsIdleResourcesForever(): void
    {
        $clock = new ManualClock();
        $pool = $this->pool(new PoolConfiguration(maxIdleTimeSec: 0), $clock);
        $resource = $pool->acquire();
        $pool->release($resource);

        $clock->advance(86_400.0 * 365);

        self::assertSame($resource, $pool->acquire());
    }

    public function testWarmedUpResourcesAgeFromTheirCreation(): void
    {
        $clock = new ManualClock();
        $pool = $this->pool(new PoolConfiguration(minSize: 2, maxIdleTimeSec: 60, warmupOnCreate: true), $clock);

        $clock->advance(61.0);
        $pool->acquire();

        self::assertSame(2, $pool->statistics->idleEvictions);
        self::assertSame(3, $pool->statistics->totalCreated);
        self::assertSame(1, $pool->size);
    }

    public function testTheHealthCheckRunsOnlyWhenConfigured(): void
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

    public function testTheGivenHealthCheckerDecides(): void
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

    public function testACheckThatThrowsCountsAsUnhealthy(): void
    {
        $pool = $this->pool();
        $resource = $pool->acquire();
        $resource->failHealthCheckWith(new \RuntimeException('connection reset'));
        $pool->release($resource);

        self::assertNotSame($resource, $pool->acquire());
        self::assertTrue($resource->isClosed());
        self::assertSame(1, $pool->statistics->healthCheckFailures);
    }

    public function testACloseThatThrowsStillDiscardsTheResource(): void
    {
        $pool = $this->pool();
        $resource = $pool->acquire();
        $resource->failCloseWith(new \RuntimeException('socket already gone'));

        $pool->destroy($resource);

        self::assertSame(0, $pool->size);
        self::assertSame(1, $pool->statistics->totalDestroyed);
    }

    public function testCloseDiscardsIdleAndLentResources(): void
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

    public function testExhaustionReportsHowFullThePoolWas(): void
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

    public function testAPoolWithNoAcquisitionsHasAFullSuccessRate(): void
    {
        self::assertSame(1.0, (new PoolStatistics())->successRate);
    }

    public function testTheIdleLimitCannotBeNegative(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"maxIdleTimeSec" must be >= 0 (0 means no limit).');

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
