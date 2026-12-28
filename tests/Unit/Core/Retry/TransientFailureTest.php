<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Core\Retry;

use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\DeadlineExceeded;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\PermissionDenied;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\ResourceExhausted;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Unauthenticated;
use KaririCode\Contract\Exception\Validation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RetryConfiguration::class)]
#[CoversClass(RetryExecutor::class)]
#[CoversClass(FixedBackoff::class)]
final class TransientFailureTest extends TestCase
{
    #[Test]
    public function onlyTheRuntimeFamilyAndForeignThrowablesAreTransient(): void
    {
        self::assertTrue(RetryConfiguration::isTransient(new class extends \RuntimeException implements Runtime {}));
        self::assertTrue(RetryConfiguration::isTransient(new \RuntimeException('outside the contract')));
        self::assertFalse(RetryConfiguration::isTransient(new class extends \LogicException implements Configuration {}));
    }

    /**
     * ADR-011: the category decides, as KaririCode Specification ADR-001 asks.
     *
     * @return iterable<string, array{\Throwable, bool}>
     */
    public static function failuresByCategory(): iterable
    {
        yield 'Runtime' => [new class extends \RuntimeException implements Runtime {}, true];
        yield 'Conflict' => [new class extends \RuntimeException implements Conflict {}, true];
        yield 'ResourceExhausted' => [new class extends \RuntimeException implements ResourceExhausted {
            public ?int $retryAfterSeconds = null;
        }, true];
        yield 'DeadlineExceeded' => [new class extends \RuntimeException implements DeadlineExceeded {}, true];
        yield 'no family' => [new \RuntimeException('outside the contract'), true];
        yield 'Validation' => [new class extends \RuntimeException implements Validation {}, false];
        yield 'Protocol' => [new class extends \RuntimeException implements Protocol {}, false];
        yield 'NotFound' => [new class extends \RuntimeException implements NotFound {}, false];
        yield 'Unauthenticated' => [new class extends \RuntimeException implements Unauthenticated {}, false];
        yield 'PermissionDenied' => [new class extends \RuntimeException implements PermissionDenied {}, false];
        yield 'Configuration' => [new class extends \LogicException implements Configuration {}, false];
        yield 'ContainerFailure' => [new class extends \RuntimeException implements ContainerFailure {}, false];
        yield 'engine error' => [new \TypeError('null given'), false];
        yield 'logic error' => [new \LogicException('a bug'), false];
        yield 'two families: the fault of the server wins' => [new class extends \RuntimeException implements NotFound, Runtime {}, true];
    }

    #[DataProvider('failuresByCategory')]
    #[Test]
    public function theCategoryDecides(\Throwable $failure, bool $transient): void
    {
        self::assertSame($transient, RetryConfiguration::isTransient($failure));
    }

    #[Group('fail-closed')]
    #[Test]
    public function theDefaultExecutorDoesNotRetryAConfigurationFailure(): void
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

    #[Test]
    public function theDefaultExecutorRetriesARuntimeFailure(): void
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
