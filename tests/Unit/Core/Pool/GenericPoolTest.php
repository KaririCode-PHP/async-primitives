<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Pool;

use KaririCode\AsyncPrimitives\Core\Pool\DefaultHealthChecker;
use KaririCode\AsyncPrimitives\Core\Pool\GenericPool;
use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
use KaririCode\AsyncPrimitives\Core\Pool\PoolStatistics;
use KaririCode\AsyncPrimitives\Exception\PoolExhaustedException;
use KaririCode\AsyncPrimitives\Tests\Fixture\FakeResource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(GenericPool::class)]
#[CoversClass(PoolConfiguration::class)]
#[CoversClass(PoolStatistics::class)]
#[CoversClass(DefaultHealthChecker::class)]
#[CoversClass(PoolExhaustedException::class)]
final class GenericPoolTest extends TestCase
{
    private int $counter = 0;

    private function factory(): FakeResource
    {
        return new FakeResource('r-' . ++$this->counter);
    }

    protected function setUp(): void
    {
        $this->counter = 0;
    }

    #[Test]
    public function acquireCreatesNewResourceWhenPoolIsEmpty(): void
    {
        $pool = new GenericPool(
            factory: $this->factory(...),
            config: new PoolConfiguration(maxSize: 5),
        );

        $resource = $pool->acquire();

        self::assertInstanceOf(FakeResource::class, $resource);
        self::assertSame(1, $pool->activeCount);
        self::assertSame(0, $pool->idleCount);
    }

    #[Test]
    public function releaseReturnsResourceToIdle(): void
    {
        $pool = new GenericPool(factory: $this->factory(...));

        $resource = $pool->acquire();
        $pool->release($resource);

        self::assertSame(0, $pool->activeCount);
        self::assertSame(1, $pool->idleCount);
    }

    #[Test]
    public function acquireReusesIdleResource(): void
    {
        $pool = new GenericPool(factory: $this->factory(...));

        $first = $pool->acquire();
        $firstId = $first->id;
        $pool->release($first);

        $second = $pool->acquire();

        self::assertSame($firstId, $second->id);
        self::assertSame(1, $pool->statistics->totalCreated);
    }

    #[Test]
    public function acquireResetsResourceBeforeReuse(): void
    {
        $pool = new GenericPool(factory: $this->factory(...));

        $resource = $pool->acquire();
        $pool->release($resource);
        $pool->acquire();

        // Resource should have been reset once during reuse
        self::assertSame(1, $resource->resetCount());
    }

    #[Group('fail-closed')]
    #[Test]
    public function exhaustedPoolThrowsException(): void
    {
        $pool = new GenericPool(
            factory: $this->factory(...),
            config: new PoolConfiguration(maxSize: 2),
        );

        $pool->acquire();
        $pool->acquire();

        $this->expectException(PoolExhaustedException::class);
        $pool->acquire();
    }

    #[Group('fail-closed')]
    #[Test]
    public function unhealthyResourceIsDestroyedOnAcquire(): void
    {
        $pool = new GenericPool(
            factory: $this->factory(...),
            config: new PoolConfiguration(healthCheckOnAcquire: true),
        );

        $unhealthy = $pool->acquire();
        $unhealthy->markUnhealthy();
        $pool->release($unhealthy);

        $replacement = $pool->acquire();

        self::assertNotSame($unhealthy->id, $replacement->id);
        self::assertTrue($unhealthy->isClosed());
        self::assertSame(1, $pool->statistics->healthCheckFailures);
    }

    #[Test]
    public function warmupCreatesMinSizeResources(): void
    {
        $pool = new GenericPool(
            factory: $this->factory(...),
            config: new PoolConfiguration(minSize: 3, warmupOnCreate: true),
        );

        self::assertSame(3, $pool->idleCount);
        self::assertSame(3, $pool->size);
    }

    #[Test]
    public function closeDestroysAllResources(): void
    {
        $pool = new GenericPool(
            factory: $this->factory(...),
            config: new PoolConfiguration(warmupOnCreate: true, minSize: 2),
        );

        $active = $pool->acquire();
        $pool->close();

        self::assertTrue($active->isClosed());
        self::assertSame(0, $pool->size);
    }

    #[Test]
    public function destroyRemovesSpecificResource(): void
    {
        $pool = new GenericPool(factory: $this->factory(...));

        $resource = $pool->acquire();
        $pool->destroy($resource);

        self::assertSame(0, $pool->size);
        self::assertTrue($resource->isClosed());
    }

    #[Test]
    public function statisticsTrackOperations(): void
    {
        $pool = new GenericPool(factory: $this->factory(...));

        $r1 = $pool->acquire();
        $r2 = $pool->acquire();
        $pool->release($r1);
        $pool->destroy($r2);

        $stats = $pool->statistics;
        self::assertSame(2, $stats->totalAcquisitions);
        self::assertSame(1, $stats->totalReleases);
        self::assertSame(2, $stats->totalCreated);
        self::assertSame(1, $stats->totalDestroyed);
    }

    #[Test]
    public function poolStatisticsSuccessRate(): void
    {
        $stats = new PoolStatistics();
        $stats->recordAcquisition();
        $stats->recordAcquisition();
        $stats->recordExhaustion();

        self::assertSame(0.5, $stats->successRate);
    }

    #[Test]
    public function poolExhaustedExceptionContainsDetails(): void
    {
        try {
            throw PoolExhaustedException::exhausted(maxSize: 10, activeCount: 10);
        } catch (PoolExhaustedException $e) {
            self::assertSame(10, $e->maxSize);
            self::assertSame(10, $e->activeCount);
            self::assertSame(1100, $e->getCode());
        }
    }
}
