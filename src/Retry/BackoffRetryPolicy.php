<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Retry;

use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Contract\Resilience\RetryPolicy;

/**
 * The contract's retry policy built from this package's retry settings: an
 * attempt budget, a classification of the error and a BackoffStrategy for
 * the wait (kariricode/contract ADR-004, amendment 2.10.1).
 *
 * shouldRetry(): fewer than maxAttempts calls were made and the error is
 * retriable — by default RetryConfiguration::isTransient(). delayMilliseconds():
 * the backoff's delay for that attempt, stretched to a rejection's
 * retryAfterSeconds when a circuit breaker says when to come back.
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
 *     use KaririCode\AsyncPrimitives\Retry\BackoffRetryPolicy;
 *     use KaririCode\AsyncPrimitives\Retry\RetryExecutor;
 *
 *     $rates = RetryExecutor::run(static fn (): array => $client->fetchRates(), BackoffRetryPolicy::default());
 *
 * References: ADR-004 (Contract Retry Policy); kariricode/contract
 * Resilience\RetryPolicy and CallNotPermittedException; RFC 9110 §10.2.3
 * (Retry-After).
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

        if ($error instanceof CallNotPermittedException && $error->retryAfterSeconds !== null) {
            $delay = max($delay, $error->retryAfterSeconds * 1_000);
        }

        return max(0, $delay);
    }
}
