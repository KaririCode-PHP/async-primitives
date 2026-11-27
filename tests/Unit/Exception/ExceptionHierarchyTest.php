<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Exception;

use KaririCode\AsyncPrimitives\Exception\AsyncPrimitivesException;
use KaririCode\AsyncPrimitives\Exception\PoolExhaustedException;
use KaririCode\AsyncPrimitives\Exception\ProcessSignalException;
use KaririCode\AsyncPrimitives\Exception\RetryFailedException;
use KaririCode\AsyncPrimitives\Exception\RuntimeNotDetectedException;
use KaririCode\AsyncPrimitives\Exception\TimeoutException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AsyncPrimitivesException::class)]
#[CoversClass(RetryFailedException::class)]
#[CoversClass(PoolExhaustedException::class)]
#[CoversClass(TimeoutException::class)]
#[CoversClass(RuntimeNotDetectedException::class)]
#[CoversClass(ProcessSignalException::class)]
final class ExceptionHierarchyTest extends TestCase
{
    public function testAllExceptionsExtendBase(): void
    {
        self::assertInstanceOf(AsyncPrimitivesException::class, RetryFailedException::allAttemptsFailed(3));
        self::assertInstanceOf(AsyncPrimitivesException::class, PoolExhaustedException::exhausted(10, 10));
        self::assertInstanceOf(AsyncPrimitivesException::class, TimeoutException::exceeded(5.0));
        self::assertInstanceOf(AsyncPrimitivesException::class, RuntimeNotDetectedException::noRuntime());
        self::assertInstanceOf(AsyncPrimitivesException::class, ProcessSignalException::registrationFailed(15));
    }

    public function testRetryFailedCarriesAttemptCount(): void
    {
        $e = RetryFailedException::allAttemptsFailed(5, new \RuntimeException('inner'));

        self::assertSame(5, $e->attempts);
        self::assertSame(1000, $e->getCode());
        self::assertInstanceOf(\RuntimeException::class, $e->getPrevious());
    }

    public function testTimeoutExceptionCarriesLimit(): void
    {
        $e = TimeoutException::exceeded(30.5);

        self::assertSame(30.5, $e->limitSeconds);
        self::assertSame(1200, $e->getCode());
    }

    public function testTimeoutExceptionCustomMessage(): void
    {
        $e = TimeoutException::exceeded(10.0, 'API call timed out');

        self::assertSame('API call timed out', $e->getMessage());
    }

    public function testRuntimeNotDetectedDefaultMessage(): void
    {
        $e = RuntimeNotDetectedException::noRuntime();

        self::assertStringContainsString('async runtime', $e->getMessage());
        self::assertSame(1300, $e->getCode());
    }

    public function testProcessSignalExceptionWithReason(): void
    {
        $e = ProcessSignalException::registrationFailed(SIGTERM, 'handler failed');

        self::assertStringContainsString('handler failed', $e->getMessage());
        self::assertSame(1400, $e->getCode());
    }
}
