<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Contract\Exception\Runtime;

/**
 * Immutable retry configuration.
 *
 * Groups all retry-related settings into a single value object
 * that can be shared across components via DI.
 *
 * References: ADR-002 (readonly vs final class + private(set)); ADR-004
 * (Contract Retry Policy).
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Retry\JitteredBackoff;
 *     use KaririCode\AsyncPrimitives\Retry\RetryConfiguration;
 *
 *     $transientOnly = new RetryConfiguration(new JitteredBackoff(), maxAttempts: 5); // Runtime-family failures only
 *     $custom = new RetryConfiguration(new JitteredBackoff(), isRetriable: static fn (\Throwable $e): bool => $e instanceof \PDOException);
 *
 * @since 4.0.0
 */
final readonly class RetryConfiguration
{
    /** @var \Closure(\Throwable): bool */
    private \Closure $isRetriable;

    /**
     * @param BackoffStrategy             $backoff      Delay calculation strategy
     * @param int                         $maxAttempts  Default max attempts (≥1)
     * @param null|callable(\Throwable): bool $isRetriable Predicate; null = retry everything
     */
    public function __construct(
        public BackoffStrategy $backoff,
        public int $maxAttempts = 3,
        ?callable $isRetriable = null,
    ) {
        if ($maxAttempts < 1) {
            throw InvalidConfigurationException::invalidValue('maxAttempts', 'must be >= 1 (the first call counts)');
        }

        $this->isRetriable = $isRetriable !== null
            ? $isRetriable(...)
            : self::isTransient(...);
    }

    public function shouldRetry(\Throwable $throwable): bool
    {
        return ($this->isRetriable)($throwable);
    }

    /**
     * Whether retrying may help, by contract family (Spec V4.3.3 §8.4): a
     * Runtime fault may succeed later; any other family (Configuration,
     * Validation, Protocol, NotFound, ContainerFailure) fails the same way
     * again. Throwables outside the contract are treated as transient.
     */
    public static function isTransient(\Throwable $throwable): bool
    {
        return !$throwable instanceof ExceptionInterface || $throwable instanceof Runtime;
    }
}
