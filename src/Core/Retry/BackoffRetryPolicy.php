<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Retry;

use KaririCode\Contract\Resilience\RetryPolicy;
use KaririCode\Exception\Failure;

/**
 * The contract's retry policy built from this package's retry settings: an
 * attempt budget, a classification of the error and a BackoffStrategy for
 * the wait (kariricode/contract ADR-004, amendment 2.10.1).
 *
 * shouldRetry(): fewer than maxAttempts calls were made and the error is
 * retriable — by default RetryConfiguration::isTransient(). delayMilliseconds():
 * the backoff's delay for that attempt, stretched to the failure's own
 * delay when it has one: a ResourceExhausted failure's retryAfterSeconds
 * (a rate limit) or a circuit breaker's rejection, as kariricode/exception's
 * Failure reads them.
 *
 * Preconditions: $attempt counts the calls already made, all failed, as the
 * contract defines it; delayMilliseconds() is asked after shouldRetry()
 * returned true.
 *
 * Thread-safety: holds no state of its own, so one instance serves
 * concurrent retries when its backoff is stateless too (fixed, linear,
 * exponential, full or equal jitter). Decorrelated jitter remembers the
 * previous delay: give each concurrent retry sequence its own policy.
 *
 * Side effects: none; a jittered backoff draws random numbers.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Retry\BackoffRetryPolicy;
 * use KaririCode\AsyncPrimitives\Core\Retry\LinearBackoff;
 * use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
 *
 * $policy = new BackoffRetryPolicy(
 *     new RetryConfiguration(new LinearBackoff(baseDelayMs: 200), maxAttempts: 3),
 * );
 * $busy = new \RuntimeException('busy');
 *
 * assert($policy->shouldRetry($busy, 2) && !$policy->shouldRetry($busy, 3));
 * assert($policy->delayMilliseconds($busy, 2) === 400);
 * assert(!$policy->shouldRetry(new \LogicException('bad argument'), 1));
 * ```
 *
 * References: ADR-004 (Contract Retry Policy), ADR-011 (retry by
 * category); kariricode/contract Resilience\RetryPolicy,
 * CallNotPermittedException and Exception\ResourceExhausted; RFC 9110
 * §10.2.3 (Retry-After); KaririCode Specification ADR-001.
 *
 * @see https://aws.amazon.com/blogs/architecture/exponential-backoff-and-jitter/
 *
 * @since 4.1.0
 *
 * @api
 */
final readonly class BackoffRetryPolicy implements RetryPolicy
{
    public function __construct(
        private RetryConfiguration $configuration,
    ) {}

    /** Three attempts, exponential backoff with full jitter (Brooker 2015). */
    public static function default(): self
    {
        return new self(new RetryConfiguration(new JitteredBackoff()));
    }

    #[\Override]
    public function shouldRetry(\Throwable $error, int $attempt): bool
    {
        return $attempt < $this->configuration->maxAttempts && $this->configuration->shouldRetry($error);
    }

    #[\Override]
    public function delayMilliseconds(\Throwable $error, int $attempt): int
    {
        $delay = $this->configuration->backoff->calculateDelay($attempt);
        $retryAfterSeconds = Failure::of($error)->retryAfterSeconds;

        if ($retryAfterSeconds !== null) {
            $delay = max($delay, min($retryAfterSeconds, intdiv(\PHP_INT_MAX, 1_000)) * 1_000);
        }

        return max(0, $delay);
    }
}
