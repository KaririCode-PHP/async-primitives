<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Unit\Exception;

use KaririCode\AsyncPrimitives\Exception\AsyncCode;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use KaririCode\AsyncPrimitives\Exception\PoolExhaustedException;
use KaririCode\AsyncPrimitives\Exception\ProcessSignalException;
use KaririCode\AsyncPrimitives\Exception\RetryFailedException;
use KaririCode\AsyncPrimitives\Exception\TimeoutException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\DeadlineExceeded;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Exception\Category;
use KaririCode\Exception\CodeBlock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AsyncCode::class)]
#[CoversClass(RetryFailedException::class)]
#[CoversClass(PoolExhaustedException::class)]
#[CoversClass(TimeoutException::class)]
#[CoversClass(ProcessSignalException::class)]
#[CoversClass(InvalidConfigurationException::class)]
final class ExceptionCatalogueTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(): \Throwable, AsyncCode, class-string, string}>
     */
    public static function factories(): iterable
    {
        yield 'retry failed' => [static fn() => RetryFailedException::allAttemptsFailed(3), AsyncCode::RetryFailed, Runtime::class, 'failed after 3 attempt(s)'];
        yield 'fallbacks failed' => [static fn() => RetryFailedException::allFallbacksFailed(2), AsyncCode::FallbacksFailed, Runtime::class, 'All 2 operation(s) of the fallback chain failed'];
        yield 'pool exhausted' => [static fn() => PoolExhaustedException::exhausted(10, 10), AsyncCode::PoolExhausted, Runtime::class, '10 of 10 resources are in use'];
        yield 'timeout exceeded' => [static fn() => TimeoutException::exceeded(1.5), AsyncCode::TimeoutExceeded, DeadlineExceeded::class, 'The operation did not finish within 1.5s and was interrupted'];
        yield 'completed late' => [static fn() => TimeoutException::completedLate(2.0, 2.3456, 'report'), AsyncCode::CompletedLate, DeadlineExceeded::class, 'The operation finished over the 2s limit; it was not interrupted.'];
        yield 'signal' => [static fn() => ProcessSignalException::pcntlUnavailable(9999), AsyncCode::SignalRegistrationFailed, Configuration::class, 'The handler for signal 9999 could not be installed: ext-pcntl is not available.'];
        yield 'configuration floor' => [static fn() => InvalidConfigurationException::belowMinimum('maxSize', 1), AsyncCode::InvalidConfiguration, Configuration::class, 'The configuration value "maxSize" must be >= 1.'];
    }

    /**
     * The other rules and the deprecated constructors of 5.x, beside the one
     * factory per code above (ADR-013).
     *
     * @return iterable<string, array{\Closure(): \Throwable, AsyncCode, class-string, string}>
     */
    public static function rules(): iterable
    {
        yield 'uncatchable signal' => [static fn() => ProcessSignalException::uncatchable(9), AsyncCode::SignalRegistrationFailed, Configuration::class, 'SIGKILL and SIGSTOP cannot be caught.'];
        yield 'no such signal' => [static fn() => ProcessSignalException::notASignal(0), AsyncCode::SignalRegistrationFailed, Configuration::class, 'it is not a signal number on this platform.'];
        yield 'refused signal' => [static fn() => ProcessSignalException::refused(15), AsyncCode::SignalRegistrationFailed, Configuration::class, 'pcntl_signal() refused it.'];
        yield 'signal, deprecated' => [static fn() => ProcessSignalException::registrationFailed(9999, 'ext-pcntl is not available'), AsyncCode::SignalRegistrationFailed, Configuration::class, 'could not be installed: "ext-pcntl is not available".'];
        yield 'configuration seconds' => [static fn() => InvalidConfigurationException::notPositive('defaultSeconds'), AsyncCode::InvalidConfiguration, Configuration::class, 'The configuration value "defaultSeconds" must be a finite number above 0.'];
        yield 'configuration finite floor' => [static fn() => InvalidConfigurationException::notFiniteOrBelow('multiplier', 1.0), AsyncCode::InvalidConfiguration, Configuration::class, 'The configuration value "multiplier" must be a finite number >= 1.'];
        yield 'configuration range' => [static fn() => InvalidConfigurationException::outsideRange(field: 'jitterFactor', minimum: 0.0, maximum: 0.5), AsyncCode::InvalidConfiguration, Configuration::class, 'The configuration value "jitterFactor" must be between 0 and 0.5.'];
        yield 'configuration order' => [static fn() => InvalidConfigurationException::belowOther('maxDelayMs', 'baseDelayMs'), AsyncCode::InvalidConfiguration, Configuration::class, 'The configuration value "maxDelayMs" must be >= "baseDelayMs".'];
        yield 'configuration cap' => [static fn() => InvalidConfigurationException::aboveOther('minSize', 'maxSize'), AsyncCode::InvalidConfiguration, Configuration::class, 'The configuration value "minSize" must not exceed "maxSize".'];
        yield 'configuration, deprecated' => [static fn() => InvalidConfigurationException::invalidValue('maxSize', 'must be >= 1'), AsyncCode::InvalidConfiguration, Configuration::class, 'The configuration value "maxSize" must be >= 1.'];
    }

    /**
     * @param \Closure(): \Throwable $factory
     * @param class-string           $family
     */
    #[Test]
    #[DataProvider('rules')]
    public function everyRuleCarriesItsCodeFamilyAndFixedText(\Closure $factory, AsyncCode $code, string $family, string $message): void
    {
        $this->everyFactoryCarriesItsCodeFamilyAndPrefixedMessage($factory, $code, $family, $message);
    }

    /**
     * @param \Closure(): \Throwable $factory
     * @param class-string           $family
     */
    #[Test]
    #[DataProvider('factories')]
    public function everyFactoryCarriesItsCodeFamilyAndPrefixedMessage(\Closure $factory, AsyncCode $code, string $family, string $message): void
    {
        $exception = $factory();

        self::assertInstanceOf($family, $exception);
        self::assertSame($code->value, $exception->getCode());
        self::assertTrue(property_exists($exception, 'errorCode'));
        self::assertSame($code, $exception->errorCode);
        self::assertStringStartsWith('[AP_' . $code->value . '] ', $exception->getMessage());
        self::assertStringContainsString($message, $exception->getMessage());
    }

    #[Test]
    public function everyCodeHasAFactoryAndSitsInTheApBlock(): void
    {
        $used = array_map(static fn(array $row): AsyncCode => $row[1], iterator_to_array(self::factories()));

        self::assertEqualsCanonicalizing(AsyncCode::cases(), array_values($used), 'one factory per code, no orphan codes');
        self::assertSame('AP', AsyncCode::prefix());
        self::assertEquals(new CodeBlock(1000, 1499), AsyncCode::block());

        foreach (AsyncCode::cases() as $code) {
            self::assertTrue(AsyncCode::block()->contains($code->value), $code->name);
        }
    }

    #[Test]
    public function failuresCarryWhatTheCallerNeeds(): void
    {
        $cause = new \RuntimeException('connection refused');
        $retry = RetryFailedException::allAttemptsFailed(4, $cause);
        $pool = PoolExhaustedException::exhausted(8, 8);
        $late = TimeoutException::completedLate(1.0, 1.2);
        $interrupted = TimeoutException::exceeded(0.25, 'fetch rates');

        self::assertSame(4, $retry->attempts);
        self::assertSame($cause, $retry->getPrevious());
        self::assertSame(3, RetryFailedException::allFallbacksFailed(3)->attempts);
        self::assertNull(RetryFailedException::allFallbacksFailed(3)->getPrevious());
        self::assertSame([8, 8], [$pool->maxSize, $pool->activeCount]);
        self::assertTrue($late->operationCompleted);
        self::assertSame(1.0, $late->limitSeconds);
        self::assertFalse($interrupted->operationCompleted);
        self::assertSame(['[AP_1200] The operation did not finish within 0.25s and was interrupted.', 'fetch rates'], [$interrupted->getMessage(), $interrupted->operation]);
        self::assertSame(['', 1.2], [$late->operation, $late->elapsedSeconds]);
        self::assertSame([null, ''], [$interrupted->elapsedSeconds, TimeoutException::exceeded(1.0)->operation]);
        self::assertStringEndsWith('The handler for signal 9999 could not be installed.', ProcessSignalException::registrationFailed(9999)->getMessage());
        self::assertSame(9999, ProcessSignalException::refused(9999)->signal);
    }

    /** ADR-012: an edge answers a time limit as DeadlineExceeded (504, DEADLINE_EXCEEDED), still a Runtime failure. */
    #[Test]
    public function aTimeLimitIsADeadlineThatEveryCatchOfRuntimeStillCatches(): void
    {
        foreach ([TimeoutException::exceeded(1.0), TimeoutException::completedLate(1.0, 1.5)] as $timeout) {
            self::assertSame(Category::DeadlineExceeded, Category::of($timeout));
            self::assertTrue((new \ReflectionClass($timeout))->implementsInterface(Runtime::class));
            self::assertTrue((new \ReflectionClass($timeout))->isSubclassOf(\KaririCode\Exception\RuntimeException::class), 'it keeps the Runtime base');
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function quotedValuesCannotBreakTheLogLine(): void
    {
        $timeout = TimeoutException::exceeded(1.0, "x\r\nInjected: 1");

        self::assertStringNotContainsString("\n", $timeout->getMessage());
        self::assertStringNotContainsString('Injected', $timeout->getMessage(), 'the operation name is data, never text (ADR-013)');
        self::assertSame("x\r\nInjected: 1", $timeout->operation);
    }

    #[Test]
    public function aFiveZeroCallerCanStillBuildTheTwoExceptionsWithNew(): void
    {
        /** @psalm-suppress DeprecatedMethod the deprecated constructor is the subject of the test (ADR-014) */
        $configuration = new InvalidConfigurationException(AsyncCode::InvalidConfiguration, 'The pool size must be positive.');
        /** @psalm-suppress DeprecatedMethod the deprecated constructor is the subject of the test (ADR-014) */
        $signal = new ProcessSignalException(AsyncCode::SignalRegistrationFailed, 'No handler.');

        self::assertSame(['[AP_' . AsyncCode::InvalidConfiguration->value . '] The pool size must be positive.', ''], [$configuration->getMessage(), $configuration->field]);
        self::assertSame(['[AP_' . AsyncCode::SignalRegistrationFailed->value . '] No handler.', 0], [$signal->getMessage(), $signal->signal]);
    }
}
