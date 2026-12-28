<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Timeout;

use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use KaririCode\AsyncPrimitives\Exception\TimeoutException;

/**
 * Stops a caller from waiting without end for a slow operation: interrupts it at
 * the limit, or reports that it finished late.
 *
 * Hard mode (ext-pcntl, outside a Fiber): a SIGALRM interrupts the
 * operation by throwing TimeoutException::exceeded() (1200) from wherever it
 * is. The alarm has one-second resolution, so limits round up to whole
 * seconds; code blocked in a C call without its own timeout is interrupted
 * when control returns to PHP, with the effects of that call done. The previous SIGALRM handler, async-signal
 * setting and any outer alarm (nested execute() calls) are restored
 * afterwards.
 *
 * Soft mode (no ext-pcntl, or inside a Fiber, where one process-wide alarm
 * would be shared by concurrent fibers): the operation cannot be
 * interrupted. If it finishes after the limit, TimeoutException::completedLate()
 * (1201) reports it — the operation's effects have already happened, so
 * callers must not blindly retry side-effecting work on this exception.
 *
 * The same late-completion check applies in hard mode to limits below the
 * alarm resolution.
 *
 * Preconditions: the limit is a finite number of seconds above 0
 * (InvalidConfigurationException 1450 otherwise). A hard interrupt needs
 * ext-pcntl, happens only outside a fiber and works in whole seconds: a
 * 0.3 s limit interrupts after 1 s. An operation that catches \Throwable can
 * swallow the interruption.
 *
 * Thread-safety: immutable. SIGALRM is one per process: nested execute()
 * calls restore the outer alarm, and code inside a fiber never arms it,
 * since fibers would overwrite each other's alarm.
 *
 * Side effects: arms SIGALRM for the duration of the call with a temporary
 * handler, then restores the previous handler and re-arms an alarm that was
 * already running.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutConfiguration;
 * use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutExecutor;
 *
 * $timeouts = new TimeoutExecutor(new TimeoutConfiguration(defaultSeconds: 5.0));
 *
 * $total = $timeouts->execute(static fn (): int => 3 * 990, overrideSeconds: 2.0);
 *
 * assert($total === 2970);
 * ```
 *
 * References: ADR-009 (Timeouts); ADR-006 (Time and Randomness: hrtime()
 * for the elapsed time); PHP manual, pcntl_alarm() and pcntl_async_signals().
 *
 * @see https://www.php.net/manual/en/function.pcntl-async-signals.php
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class TimeoutExecutor
{
    /** alarm() takes an unsigned int; longer limits are held at about 68 years. */
    private const float MAX_ALARM_SECONDS = 2_147_483_647.0;

    public function __construct(
        private TimeoutConfiguration $config = new TimeoutConfiguration(),
    ) {}

    /**
     * @template TResult
     *
     * @param callable(): TResult $operation
     *
     * @return TResult
     *
     * @throws TimeoutException when interrupted (exceeded) or finished past the limit (completedLate)
     */
    public function execute(callable $operation, ?float $overrideSeconds = null): mixed
    {
        $limit = $overrideSeconds ?? $this->config->defaultSeconds;

        if (!is_finite($limit) || $limit <= 0.0) {
            throw InvalidConfigurationException::notPositive('overrideSeconds');
        }

        $started = (int) hrtime(true);
        $result = self::canInterrupt() ? $this->executeWithAlarm($operation, $limit) : $operation();
        $elapsed = (float) ((int) hrtime(true) - $started) / 1e9;

        if ($elapsed > $limit) {
            throw TimeoutException::completedLate(limitSeconds: $limit, elapsedSeconds: $elapsed, context: $this->config->message);
        }

        return $result;
    }

    private static function canInterrupt(): bool
    {
        return \function_exists('pcntl_alarm')
            && \function_exists('pcntl_async_signals')
            && \Fiber::getCurrent() === null;
    }

    /**
     * @template TResult
     *
     * @param callable(): TResult $operation
     *
     * @return TResult
     */
    private function executeWithAlarm(callable $operation, float $limit): mixed
    {
        $outerAlarm = pcntl_alarm(0); // seconds left on an enclosing alarm, if any
        $previousHandler = pcntl_signal_get_handler(\SIGALRM);
        $previousAsync = pcntl_async_signals(true);
        $started = (int) hrtime(true);
        $context = $this->config->message;

        pcntl_signal(\SIGALRM, static function () use ($limit, $context): void {
            throw TimeoutException::exceeded($limit, $context);
        });
        pcntl_alarm((int) min(ceil($limit), self::MAX_ALARM_SECONDS));

        try {
            return $operation();
        } finally {
            // Ignored first, so a late alarm cannot interrupt the cleanup; this also drops a pending one
            pcntl_signal(\SIGALRM, \SIG_IGN);
            pcntl_alarm(0);
            /** @psalm-suppress MixedArgumentTypeCoercion a handler pcntl returned is one pcntl_signal() accepted before; is_callable() cannot narrow it to the handler signature Psalm's stub of pcntl_signal() asks for (E-077) */
            pcntl_signal(\SIGALRM, self::restorable($previousHandler));
            pcntl_async_signals($previousAsync);

            if ($outerAlarm > 0) {
                pcntl_alarm(max(1, $outerAlarm - intdiv((int) hrtime(true) - $started, 1_000_000_000)));
            }
        }
    }

    /** The handler pcntl_signal_get_handler() returned, in the type pcntl_signal() takes back. */
    private static function restorable(mixed $handler): callable|int
    {
        return \is_int($handler) || \is_callable($handler) ? $handler : \SIG_DFL;
    }
}
