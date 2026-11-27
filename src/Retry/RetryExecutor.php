<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use KaririCode\AsyncPrimitives\Contract\RetryStrategy;
use KaririCode\AsyncPrimitives\Exception\RetryFailedException;
use KaririCode\Contract\Resilience\RetryPolicy;

/**
 * Generic retry executor with pluggable backoff.
 *
 * Used by 7+ ecosystem components for resilient operation execution.
 * Overhead per retry: ~0.1 ms; memory per retry: ~256 bytes.
 *
 * Side effects: runs the operation repeatedly and blocks between attempts
 * with usleep(); under an event loop, prefer PromiseRetry.
 *
 * References: ADR-004 (Contract Retry Policy).
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Retry\ExponentialBackoff;
 *     use KaririCode\AsyncPrimitives\Retry\RetryExecutor;
 *
 *     $retry = new RetryExecutor(new ExponentialBackoff(baseDelayMs: 100, maxDelayMs: 2_000));
 *     $rates = $retry->execute(static fn (): array => $client->fetchRates(), maxAttempts: 4); // RetryFailedException after 4 failures
 *
 * @since 4.0.0
 * @implements RetryStrategy<mixed>
 */
final class RetryExecutor implements RetryStrategy
{
    /** @var \Closure(\Throwable): bool */
    private readonly \Closure $isRetriable;

    /**
     * @param BackoffStrategy                  $backoff     Delay strategy
     * @param null|callable(\Throwable): bool  $isRetriable Predicate; null = RetryConfiguration::isTransient()
     */
    public function __construct(
        private readonly BackoffStrategy $backoff,
        ?callable $isRetriable = null,
    ) {
        $this->isRetriable = $isRetriable !== null ? $isRetriable(...) : RetryConfiguration::isTransient(...);
    }

    /**
     * Create from an immutable RetryConfiguration.
     */
    public static function fromConfiguration(RetryConfiguration $config): self
    {
        return new self(
            backoff: $config->backoff,
            isRetriable: $config->shouldRetry(...),
        );
    }

    #[\Override]
    public function execute(callable $operation, int $maxAttempts = 3): mixed
    {
        return self::run($operation, new BackoffRetryPolicy(
            new RetryConfiguration($this->backoff, $maxAttempts, $this->isRetriable),
        ));
    }

    /**
     * Run $operation under any contract RetryPolicy: the policy decides
     * whether and when to call again, this method counts the calls and waits
     * (the decorator role the contract assigns to the caller).
     *
     * @throws RetryFailedException when the policy stops; the last failure is its previous
     */
    public static function run(callable $operation, RetryPolicy $policy): mixed
    {
        for ($attempt = 1; ; ++$attempt) {
            try {
                return $operation();
            } catch (\Throwable $error) {
                if (!$policy->shouldRetry($error, $attempt)) {
                    throw RetryFailedException::allAttemptsFailed(attempts: $attempt, previous: $error);
                }

                // Blocks this process; under an event loop prefer PromiseRetry or a timer
                usleep($policy->delayMilliseconds($error, $attempt) * 1_000);
            }
        }
    }
}
