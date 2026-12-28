<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Promise;

use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutConfiguration;
use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutExecutor;
use KaririCode\AsyncPrimitives\Exception\TimeoutException;

/**
 * A time limit for one call, without building a TimeoutExecutor: the same
 * hard interruption through SIGALRM where ext-pcntl allows it outside a
 * fiber, and the same late-completion report everywhere else.
 *
 * Preconditions: $seconds is a finite number above 0
 * (InvalidConfigurationException 1450 otherwise); the hard interruption
 * works in whole seconds, as TimeoutExecutor describes.
 *
 * Thread-safety: stateless; the alarm it arms is process-wide, as with
 * TimeoutExecutor.
 *
 * Side effects: arms SIGALRM around the operation when pcntl is available
 * and restores the previous handler afterwards.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Promise\PromiseTimeout;
 * use KaririCode\AsyncPrimitives\Exception\TimeoutException;
 *
 * try {
 *     PromiseTimeout::withTimeout(static fn () => usleep(20_000), 0.01);
 * } catch (TimeoutException $refused) {
 *     // the alarm counts whole seconds, so this call ran to its end and is reported late
 *     assert($refused->operationCompleted);
 * }
 *
 * assert(isset($refused));
 * assert(PromiseTimeout::withTimeout(static fn (): int => 42, 2.0) === 42);
 * ```
 *
 * References: ADR-009 (Timeouts); ADR-003 (callables, not promise types).
 *
 * @see https://www.php.net/manual/en/function.pcntl-alarm.php
 *
 * @since 4.0.0
 *
 * @api
 */
final class PromiseTimeout
{
    /**
     * @template TResult
     *
     * @param callable(): TResult $operation
     * @param float               $seconds   Timeout in seconds
     *
     * @return TResult
     *
     * @throws TimeoutException When the operation was interrupted or finished past the limit
     */
    public static function withTimeout(callable $operation, float $seconds): mixed
    {
        return (new TimeoutExecutor(new TimeoutConfiguration($seconds)))->execute($operation);
    }
}
