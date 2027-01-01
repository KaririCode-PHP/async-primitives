<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Retry;

use KaririCode\AsyncPrimitives\Contract\BackoffStrategy;
use KaririCode\AsyncPrimitives\Contract\RetryStrategy;
use KaririCode\AsyncPrimitives\Core\EventLoop\NativeRuntime;
use KaririCode\AsyncPrimitives\Exception\RetryFailedException;
use KaririCode\Contract\Resilience\RetryPolicy;

/**
 * Calls an operation again after a temporary failure, so a lost connection or a
 * busy service does not fail the work: a RetryPolicy says whether to call again and
 * how long to wait. execute() runs it with this
 * executor's backoff and classification; run() takes any implementation of
 * kariricode/contract's RetryPolicy.
 *
 * A failure that is not worth retrying (a Validation failure, a TypeError)
 * propagates as it was thrown, so an edge still maps its family; a retriable
 * failure that outlasts the retries ends in RetryFailedException (1000),
 * whose previous is the last failure. With maxAttempts 1 nothing is retried,
 * so a retriable failure propagates as it was thrown too.
 *
 * Preconditions: the operation may run more than once without harm, also after a
 * time limit; maxAttempts is at least 1 (InvalidConfigurationException
 * 1450 otherwise); a policy is stateless, as the contract requires, and
 * returns a delay of 0 or more (a negative one is treated as 0).
 *
 * Thread-safety: holds its backoff and predicate only; one instance serves
 * concurrent callers unless the backoff is decorrelated jitter.
 *
 * Side effects: runs the operation repeatedly and blocks between attempts
 * through NativeRuntime::sleep(); under an event loop, wait on a timer instead.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Retry\ExponentialBackoff;
 * use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;
 *
 * $retry = new RetryExecutor(new ExponentialBackoff(baseDelayMs: 5, maxDelayMs: 20));
 * $calls = 0;
 *
 * $status = $retry->execute(static function () use (&$calls): string {
 *     return ++$calls < 3 ? throw new \RuntimeException('gateway busy') : 'captured';
 * }, maxAttempts: 4);
 *
 * assert($status === 'captured' && $calls === 3);
 * ```
 *
 * References: ADR-004 (Contract Retry Policy); ADR-011 (retry by
 * category); ADR-013 (the instruction lane); kariricode/contract
 * Resilience\RetryPolicy.
 *
 * @see https://resilience4j.readme.io/docs/retry
 *
 * @since 4.0.0
 * @implements RetryStrategy<mixed>
 *
 * @api
 */
final readonly class RetryExecutor implements RetryStrategy
{
    /** @var \Closure(\Throwable): bool */
    private \Closure $retryPredicate;

    /**
     * @param BackoffStrategy                 $backoff     Delay strategy
     * @param null|callable(\Throwable): bool $isRetriable Predicate; null = RetryConfiguration::isTransient()
     */
    public function __construct(
        private BackoffStrategy $backoff,
        ?callable $isRetriable = null,
    ) {
        $this->retryPredicate = $isRetriable !== null ? $isRetriable(...) : RetryConfiguration::isTransient(...);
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
            new RetryConfiguration(backoff: $this->backoff, maxAttempts: $maxAttempts, isRetriable: $this->retryPredicate),
        ));
    }

    /**
     * Run $operation under any contract RetryPolicy: the policy decides
     * whether and when to call again, this method counts the calls and waits
     * (the decorator role the contract assigns to the caller).
     *
     * @template TResult
     *
     * @param callable(): TResult $operation
     *
     * @return TResult
     *
     * @throws RetryFailedException when retriable failures use up a budget of two calls or more;
     *                              the last one is its previous. A failure the policy does not
     *                              retry after a first call, which is every failure when the
     *                              budget is one call, is rethrown as it was thrown.
     */
    public static function run(callable $operation, RetryPolicy $policy): mixed
    {
        for ($attempt = 1; ; ++$attempt) {
            try {
                return $operation();
            } catch (\Throwable $error) {
                if (!$policy->shouldRetry($error, $attempt)) {
                    // A failure the policy would not retry even on a fresh budget keeps its family
                    throw $policy->shouldRetry($error, 1) ? RetryFailedException::allAttemptsFailed(attempts: $attempt, previous: $error) : $error;
                }

                // Blocks this process; under an event loop wait on a timer instead
                self::wait($policy->delayMilliseconds($error, $attempt));
            }
        }
    }

    /**
     * Waits the whole time. A signal the process handles ends one sleep(), and a
     * call before the time the failure asked for would only be refused again. A
     * handler that must end the wait throws.
     */
    private static function wait(int $milliseconds): void
    {
        $started = (int) hrtime(true);
        $left = $milliseconds;

        while ($left > 0) {
            (new NativeRuntime())->sleep($left);
            $left = $milliseconds - intdiv((int) hrtime(true) - $started, 1_000_000);
        }
    }
}
