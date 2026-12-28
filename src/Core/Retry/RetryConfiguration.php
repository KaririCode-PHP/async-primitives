<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use KaririCode\Exception\Category;

/**
 * The retry settings a component is configured with — the backoff, the
 * attempt budget and which failures are worth retrying — as one value that
 * can be shared through the container.
 *
 * isTransient(), the default classification, reads the category that
 * kariricode/exception gives the failure (KaririCode Specification
 * ADR-001, decision 4): Runtime and its subfamilies Conflict,
 * ResourceExhausted and DeadlineExceeded are retried, and so is an
 * \Exception from outside the contract; an engine \Error (TypeError,
 * ValueError …), a \LogicException, every other family and a PSR-11
 * container exception fail the same way on every attempt.
 *
 * Preconditions: maxAttempts counts every call, the first one included, and
 * is at least 1, or the constructor throws InvalidConfigurationException
 * (1450); the predicate must not throw.
 *
 * Thread-safety: immutable, but the predicate and the backoff are shared
 * with every copy: a decorrelated JitteredBackoff needs one configuration
 * per concurrent retry sequence.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Retry\JitteredBackoff;
 * use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
 *
 * $transientOnly = new RetryConfiguration(new JitteredBackoff(), maxAttempts: 5);
 * $busyOnly = new RetryConfiguration(
 *     new JitteredBackoff(),
 *     isRetriable: static fn (\Throwable $error): bool => $error->getMessage() === 'busy',
 * );
 *
 * assert($transientOnly->shouldRetry(new \RuntimeException('connection reset')));
 * assert(!$transientOnly->shouldRetry(new \TypeError('wrong type')));
 * assert(!$busyOnly->shouldRetry(new \RuntimeException('connection reset')));
 * ```
 *
 * References: ADR-002 (readonly vs final class + private(set)); ADR-004
 * (Contract Retry Policy); ADR-011 (retry by category); ADR-013 (the
 * predicate's name); KaririCode Spec V4.3.3 §8.4; KaririCode Specification
 * ADR-001.
 *
 * @see https://resilience4j.readme.io/docs/retry
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class RetryConfiguration
{
    /** @var \Closure(\Throwable): bool */
    private \Closure $retryPredicate;

    /**
     * @param BackoffStrategy                 $backoff     Delay calculation strategy
     * @param int                             $maxAttempts Calls allowed, the first one included (≥1)
     * @param null|callable(\Throwable): bool $isRetriable Predicate; null = isTransient()
     */
    public function __construct(
        public BackoffStrategy $backoff,
        public int $maxAttempts = 3,
        ?callable $isRetriable = null,
    ) {
        if ($maxAttempts < 1) {
            throw InvalidConfigurationException::belowMinimum('maxAttempts', 1);
        }

        $this->retryPredicate = $isRetriable !== null
            ? $isRetriable(...)
            : self::isTransient(...);
    }

    public function shouldRetry(\Throwable $throwable): bool
    {
        return ($this->retryPredicate)($throwable);
    }

    /**
     * Whether retrying may help, by category (Spec 4.6.1 §8.4; Specification
     * ADR-001): Runtime, Conflict, ResourceExhausted and DeadlineExceeded
     * may succeed later; Validation, Protocol, NotFound, Unauthenticated,
     * PermissionDenied, Configuration and ContainerFailure fail the same way
     * again. A Throwable without a family is transient unless it is an engine
     * \Error or a \LogicException; \PDOException, say, is retried.
     */
    public static function isTransient(\Throwable $throwable): bool
    {
        return match (Category::of($throwable)) {
            Category::Conflict, Category::ResourceExhausted, Category::DeadlineExceeded, Category::Runtime => true,
            Category::Internal => !$throwable instanceof \Error && !$throwable instanceof \LogicException,
            Category::Validation, Category::Protocol, Category::NotFound, Category::Unauthenticated,
            Category::PermissionDenied, Category::Configuration, Category::ContainerFailure => false,
        };
    }
}
