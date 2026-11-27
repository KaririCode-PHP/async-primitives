<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Promise;

use KaririCode\AsyncPrimitives\Exception\TimeoutException;

/**
 * Timeout wrapper for any callable that returns a value.
 *
 * In synchronous PHP (PHP-FPM), uses pcntl_alarm() when ext-pcntl
 * is available, otherwise enforces a pre-check wall-clock deadline.
 * In coroutine runtimes (Swoole, Revolt), prefer the runtime's
 * native timeout mechanism via AsyncRuntime::delay().
 *
 * Side effects: withTimeout() arms SIGALRM (pcntl_alarm) around the
 * operation when pcntl is available and restores the previous handler
 * afterwards.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Promise\PromiseTimeout;
 *
 *     // TimeoutException after 1.5 s (SIGALRM when pcntl is available)
 *     $report = PromiseTimeout::withTimeout(static fn (): string => $renderer->render(), 1.5);
 *
 * @since 4.0.0
 */
final class PromiseTimeout
{
    /**
     * Execute a callable with a wall-clock timeout.
     *
     * @template TResult
     *
     * @param callable(): TResult $operation
     * @param float               $seconds   Timeout in seconds
     *
     * @return TResult
     *
     * @throws TimeoutException When the operation exceeds the limit
     */
    public static function withTimeout(callable $operation, float $seconds): mixed
    {
        $deadline = (int) hrtime(true) + (int) ($seconds * 1_000_000_000.0);

        if (\function_exists('pcntl_alarm') && \function_exists('pcntl_signal')) {
            return self::executeWithPcntl($operation, $seconds);
        }

        // Fallback: execute and check wall clock after completion
        $result = $operation();

        if ((int) hrtime(true) > $deadline) {
            throw TimeoutException::exceeded($seconds);
        }

        return $result;
    }

    /**
     * @template TResult
     *
     * @param callable(): TResult $operation
     *
     * Note: pcntl_alarm() only supports whole-second resolution;
     * sub-second values are rounded up via ceil().
     */
    private static function executeWithPcntl(callable $operation, float $seconds): mixed
    {
        $timedOut = false;

        // Capture the current handler BEFORE overriding — pcntl_signal()
        // returns bool (not the previous handler), so we must query it.
        $previousHandler = pcntl_signal_get_handler(SIGALRM);

        pcntl_signal(SIGALRM, static function () use (&$timedOut): void {
            $timedOut = true;
        });

        pcntl_alarm((int) ceil($seconds));

        try {
            $result = $operation();

            if ($timedOut) {
                throw TimeoutException::exceeded($seconds);
            }

            return $result;
        } finally {
            pcntl_alarm(0);
            // Restore previous handler to avoid leaking signal state
            pcntl_signal(SIGALRM, $previousHandler);
        }
    }
}
