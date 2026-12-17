<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Promise;

use KaririCode\AsyncPrimitives\Core\Promise\PromiseFallback;
use KaririCode\AsyncPrimitives\Core\Promise\PromiseRetry;
use KaririCode\AsyncPrimitives\Core\Promise\PromiseTimeout;
use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PromiseFallback::class)]
#[CoversClass(PromiseRetry::class)]
#[CoversClass(PromiseTimeout::class)]
final class PromiseHelpersTest extends TestCase
{
    // ── PromiseFallback ───────────────────────────────────────────

    #[Test]
    public function fallbackReturnsPrimaryResult(): void
    {
        $result = PromiseFallback::withFallbacks(
            fn() => 'primary',
            [fn() => 'fallback'],
        );

        self::assertSame('primary', $result);
    }

    #[Test]
    public function fallbackUsesAlternativeOnPrimaryFailure(): void
    {
        $result = PromiseFallback::withFallbacks(
            fn() => throw new \RuntimeException('primary failed'),
            [fn() => 'fallback-1'],
        );

        self::assertSame('fallback-1', $result);
    }

    #[Test]
    public function fallbackTriesMultipleAlternatives(): void
    {
        $result = PromiseFallback::withFallbacks(
            fn() => throw new \RuntimeException('1'),
            [
                fn() => throw new \RuntimeException('2'),
                fn() => 'third-works',
            ],
        );

        self::assertSame('third-works', $result);
    }

    #[Test]
    public function fallbackThrowsWhenAllFail(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('All 2 operation(s) of the fallback chain failed');

        PromiseFallback::withFallbacks(
            fn() => throw new \RuntimeException('primary'),
            [fn() => throw new \RuntimeException('fallback')],
        );
    }

    // ── PromiseRetry ──────────────────────────────────────────────

    #[Test]
    public function promiseRetrySucceedsOnFirstAttempt(): void
    {
        $result = PromiseRetry::execute(fn() => 'ok', new RetryConfiguration(new FixedBackoff(1), maxAttempts: 3));

        self::assertSame('ok', $result);
    }

    #[Test]
    public function promiseRetryRetriesOnFailure(): void
    {
        $count = 0;

        $result = PromiseRetry::execute(function () use (&$count) {
            ++$count;
            if ($count < 3) {
                throw new \RuntimeException('retry');
            }

            return 'recovered';
        }, new RetryConfiguration(new FixedBackoff(1), maxAttempts: 5));

        self::assertSame('recovered', $result);
        self::assertSame(3, $count);
    }

    // ── PromiseTimeout ────────────────────────────────────────────

    #[Test]
    public function timeoutPassesWhenOperationIsFast(): void
    {
        $result = PromiseTimeout::withTimeout(
            fn() => 'fast',
            seconds: 10.0,
        );

        self::assertSame('fast', $result);
    }
}
