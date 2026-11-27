<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Retry;

use KaririCode\AsyncPrimitives\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Retry\RetryExecutor;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RetryConfiguration::class)]
#[CoversClass(RetryExecutor::class)]
#[CoversClass(FixedBackoff::class)]
final class TransientFailureTest extends TestCase
{
    public function testOnlyTheRuntimeFamilyAndForeignThrowablesAreTransient(): void
    {
        self::assertTrue(RetryConfiguration::isTransient(new class extends \RuntimeException implements Runtime {}));
        self::assertTrue(RetryConfiguration::isTransient(new \RuntimeException('outside the contract')));
        self::assertFalse(RetryConfiguration::isTransient(new class extends \LogicException implements Configuration {}));
    }

    public function testTheDefaultExecutorDoesNotRetryAConfigurationFailure(): void
    {
        $attempts = 0;

        try {
            (new RetryExecutor(new FixedBackoff(1)))->execute(static function () use (&$attempts): never {
                ++$attempts;

                throw new class ('bad setting') extends \LogicException implements Configuration {};
            }, 3);
        } catch (\Throwable) {
        }

        self::assertSame(1, $attempts);
    }

    public function testTheDefaultExecutorRetriesARuntimeFailure(): void
    {
        $attempts = 0;

        try {
            (new RetryExecutor(new FixedBackoff(1)))->execute(static function () use (&$attempts): never {
                ++$attempts;

                throw new class ('store unavailable') extends \RuntimeException implements Runtime {};
            }, 3);
        } catch (\Throwable) {
        }

        self::assertSame(3, $attempts);
    }
}
