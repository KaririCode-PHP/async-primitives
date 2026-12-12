<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Contract\Exception\Runtime;

/**
 * The retry settings a component is configured with — the backoff, the
 * attempt budget and which failures are worth retrying — as one value that
 * can be shared through the container.
 *
 * isTransient(), the default classification, retries a kariricode/contract
 * Runtime failure and an \Exception from outside the contract, and never an
 * engine \Error (TypeError, ValueError …), a \LogicException or another
 * contract family: those fail the same way on every attempt.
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
 *     use KaririCode\AsyncPrimitives\Retry\JitteredBackoff;
 *     use KaririCode\AsyncPrimitives\Retry\RetryConfiguration;
 *
 *     $transientOnly = new RetryConfiguration(new JitteredBackoff(), maxAttempts: 5);
 *     $deadlocksOnly = new RetryConfiguration(new JitteredBackoff(), isRetriable: static fn (\Throwable $e): bool => $e instanceof \PDOException && $e->getCode() === '40001');
 *
 * References: ADR-002 (readonly vs final class + private(set)); ADR-004
 * (Contract Retry Policy); KaririCode Spec V4.3.3 §8.4.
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
    private \Closure $isRetriable;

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
     * Whether retrying may help (Spec V4.3.3 §8.4): a Runtime failure may
     * succeed later; any other contract family (Configuration, Validation,
     * Protocol, NotFound, ContainerFailure), an engine \Error and a
     * \LogicException fail the same way again. Other exceptions from outside
     * the contract, such as \PDOException, count as transient.
     */
    public static function isTransient(\Throwable $throwable): bool
    {
        if ($throwable instanceof ExceptionInterface) {
            return $throwable instanceof Runtime;
        }

        return !$throwable instanceof \Error && !$throwable instanceof \LogicException;
    }
}
