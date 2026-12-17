<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Property;

use Eris\Generators;
use Eris\TestTrait;
use KaririCode\AsyncPrimitives\Core\Retry\BackoffRetryPolicy;
use KaririCode\AsyncPrimitives\Core\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\JitteredBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\JitterMode;
use KaririCode\AsyncPrimitives\Core\Retry\LinearBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Backoff strategies and the retry policy keep the bounds they document.
 *
 * Property-based (Spec V4.3.3 §19.3): each property runs over generated
 * inputs; a failure is shrunk to the smallest counterexample, and ERIS_SEED
 * reproduces a run.
 */
#[CoversClass(ExponentialBackoff::class)]
#[CoversClass(LinearBackoff::class)]
#[CoversClass(FixedBackoff::class)]
#[CoversClass(JitteredBackoff::class)]
#[CoversClass(BackoffRetryPolicy::class)]
#[CoversClass(RetryConfiguration::class)]
final class BackoffPropertiesTest extends TestCase
{
    use TestTrait;

    #[Test]
    public function exponentialDelaysGrowUpToTheCap(): void
    {
        $this->forAll(Generators::choose(1, 1_000), Generators::choose(1, 60_000), Generators::choose(1, 40))
            ->then(function (int $base, int $cap, int $attempt): void {
                $backoff = new ExponentialBackoff(baseDelayMs: $base, multiplier: 2.0, maxDelayMs: max($base, $cap), jitterFactor: 0.0);

                self::assertLessThanOrEqual($backoff->maxDelayMs, $backoff->calculateDelay($attempt));
                self::assertLessThanOrEqual($backoff->calculateDelay($attempt + 1), $backoff->calculateDelay($attempt), 'never shrinks');
            });
    }

    #[Test]
    public function linearDelaysAreBaseTimesAttemptCapped(): void
    {
        $this->forAll(Generators::choose(1, 1_000), Generators::choose(1, 60_000), Generators::choose(1, 100))
            ->then(function (int $base, int $cap, int $attempt): void {
                $cap = max($base, $cap);

                self::assertSame(min($base * $attempt, $cap), (new LinearBackoff($base, $cap))->calculateDelay($attempt));
            });
    }

    #[Test]
    public function fixedDelaysNeverChange(): void
    {
        $this->forAll(Generators::choose(0, 10_000), Generators::choose(1, 100))
            ->then(function (int $delay, int $attempt): void {
                self::assertSame($delay, (new FixedBackoff($delay))->calculateDelay($attempt));
            });
    }

    #[Test]
    public function everyJitterModeStaysBetweenOneMillisecondAndTheCap(): void
    {
        $this->forAll(Generators::choose(1, 1_000), Generators::choose(1, 60_000), Generators::choose(1, 30), Generators::elements(JitterMode::Full, JitterMode::Equal, JitterMode::Decorrelated))
            ->then(function (int $base, int $cap, int $attempt, JitterMode $mode): void {
                $backoff = new JitteredBackoff(baseDelayMs: $base, maxDelayMs: max($base, $cap), mode: $mode);
                $delay = $backoff->calculateDelay($attempt);

                self::assertGreaterThanOrEqual(1, $delay);
                self::assertLessThanOrEqual($backoff->maxDelayMs, $delay);
            });
    }

    #[Test]
    public function thePolicyRetriesOnlyWhileTheBudgetLasts(): void
    {
        $this->forAll(Generators::choose(1, 10), Generators::choose(1, 20))
            ->then(function (int $maxAttempts, int $attempt): void {
                $policy = new BackoffRetryPolicy(new RetryConfiguration(new FixedBackoff(5), $maxAttempts));

                self::assertSame($attempt < $maxAttempts, $policy->shouldRetry(new \RuntimeException('transient'), $attempt));
                self::assertGreaterThanOrEqual(0, $policy->delayMilliseconds(new \RuntimeException('transient'), $attempt));
            });
    }
}
