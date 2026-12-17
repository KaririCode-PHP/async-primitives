<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Integration;

use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Integration\ArfaBridge;
use KaririCode\AsyncPrimitives\Tests\Fixture\FakeResource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ArfaBridge::class)]
final class ArfaBridgeTest extends TestCase
{
    #[Test]
    public function executeSuccessRecordsMetrics(): void
    {
        $bridge = new ArfaBridge(new RetryConfiguration(new FixedBackoff(1)));

        $result = $bridge->execute('test.op', fn() => 42);

        self::assertSame(42, $result);

        $snapshot = $bridge->metrics->snapshot();
        self::assertSame(1, $snapshot->counters['test.op.success'] ?? 0);
        self::assertArrayHasKey('test.op', $snapshot->latencies);
    }

    #[Test]
    public function theLatencyOfTheWholeCallIsRecordedInMilliseconds(): void
    {
        $bridge = new ArfaBridge(new RetryConfiguration(new FixedBackoff(0)));

        $bridge->execute('slow.op', static function (): string {
            usleep(20_000);

            return 'done';
        });

        $latency = $bridge->metrics->snapshot()->latencies['slow.op'];
        self::assertGreaterThanOrEqual(20.0, $latency);
        self::assertLessThan(1_000.0, $latency);
    }

    #[Test]
    public function executeFailureRecordsMetrics(): void
    {
        $bridge = new ArfaBridge(new RetryConfiguration(new FixedBackoff(1), maxAttempts: 2));

        try {
            $bridge->execute(
                'failing.op',
                fn() => throw new \RuntimeException('fail'),
                maxAttempts: 1,
            );
        } catch (\RuntimeException) {
            // One attempt allowed, so nothing was retried and the failure is not wrapped
        }

        $snapshot = $bridge->metrics->snapshot();
        self::assertSame(1, $snapshot->counters['failing.op.failure'] ?? 0);
    }

    #[Test]
    public function executeRetriesBeforeSuccess(): void
    {
        $bridge = new ArfaBridge(new RetryConfiguration(new FixedBackoff(1), maxAttempts: 5));

        $attempts = 0;
        $result = $bridge->execute('retry.op', function () use (&$attempts) {
            ++$attempts;
            if ($attempts < 3) {
                throw new \RuntimeException('transient');
            }

            return 'recovered';
        });

        self::assertSame('recovered', $result);
    }

    #[Test]
    public function createPoolReturnsConfiguredPool(): void
    {
        $bridge = new ArfaBridge();
        $counter = 0;

        $pool = $bridge->createPool(
            factory: fn() => new FakeResource('r-' . ++$counter),
            config: new PoolConfiguration(minSize: 2, maxSize: 5, warmupOnCreate: true),
        );

        self::assertSame(2, $pool->idleCount);

        $resource = $pool->acquire();
        self::assertInstanceOf(FakeResource::class, $resource);

        $pool->close();
    }

    #[Test]
    public function endToEndRetryPoolTimeout(): void
    {
        $bridge = new ArfaBridge(new RetryConfiguration(new FixedBackoff(1), maxAttempts: 3));

        // Simulate a service that fails once then succeeds
        $callCount = 0;

        $result = $bridge->execute('e2e.service', function () use (&$callCount) {
            ++$callCount;
            if ($callCount === 1) {
                throw new \RuntimeException('connection reset');
            }

            return ['status' => 'ok', 'data' => [1, 2, 3]];
        });

        self::assertSame('ok', $result['status']);
        self::assertSame(2, $callCount);

        $snapshot = $bridge->metrics->snapshot();
        self::assertSame(1, $snapshot->counters['e2e.service.success']);
    }
}
