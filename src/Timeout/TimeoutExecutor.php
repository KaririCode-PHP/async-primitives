<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Timeout;

use KaririCode\AsyncPrimitives\Exception\TimeoutException;

/**
 * Runs an operation under a time limit.
 *
 * Hard mode (ext-pcntl, outside a Fiber): a SIGALRM interrupts the
 * operation by throwing TimeoutException::exceeded(). The alarm has
 * one-second resolution, so limits round up to whole seconds; code blocked
 * in a C call without its own timeout is interrupted when control returns
 * to PHP. The previous SIGALRM handler, async-signal setting and any outer
 * alarm (nested execute() calls) are restored afterwards.
 *
 * Soft mode (no ext-pcntl, or inside a Fiber, where one process-wide alarm
 * would be shared by concurrent fibers): the operation cannot be
 * interrupted. If it finishes after the limit, TimeoutException::completedLate()
 * reports it — the operation's effects have already happened, so callers
 * must not blindly retry side-effecting work on this exception.
 *
 * The same late-completion check applies in hard mode to limits below the
 * alarm resolution.
 *
 * Preconditions: a hard interrupt needs ext-pcntl, happens only outside a
 * fiber and works in whole seconds: the alarm is rounded up to at least 1 s,
 * so a 0.3 s limit interrupts after 1 s. Inside a fiber, or without pcntl,
 * nothing is interrupted: an operation that returns past its limit fails
 * with TimeoutException::completedLate().
 *
 * Thread-safety: SIGALRM is one per process: nested execute() calls restore
 * the outer alarm, and code inside a fiber never arms it, since fibers would
 * overwrite each other's alarm.
 *
 * Side effects: arms SIGALRM for the duration of the call with a temporary
 * handler, then restores the previous handler and re-arms an alarm that was
 * already running.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Timeout\TimeoutExecutor;
 *
 *     $timeouts = new TimeoutExecutor();
 *     $report = $timeouts->execute(static fn (): string => $renderer->render(), overrideSeconds: 10.0); // TimeoutException past 10 s
 *
 * @since 4.0.0
 */
final class TimeoutExecutor
{
    private bool $alarmArmed = false;

    public function __construct(
        private readonly TimeoutConfiguration $config = new TimeoutConfiguration(),
    ) {}

    public function execute(callable $operation, ?float $overrideSeconds = null): mixed
    {
        $limit = $overrideSeconds ?? $this->config->defaultSeconds;
        $start = (int) hrtime(true);

        $result = self::canInterrupt()
            ? $this->executeWithAlarm($operation, $limit)
            : $operation();

        $elapsed = ((int) hrtime(true) - $start) / 1_000_000_000;

        if ($elapsed > $limit) {
            throw TimeoutException::completedLate($limit, $elapsed, $this->config->message);
        }

        return $result;
    }

    private static function canInterrupt(): bool
    {
        return \function_exists('pcntl_alarm')
            && \function_exists('pcntl_async_signals')
            && \Fiber::getCurrent() === null;
    }

    private function executeWithAlarm(callable $operation, float $limit): mixed
    {
        $outerAlarm = pcntl_alarm(0); // seconds left on an enclosing execute(), if any
        $wasArmed = $this->alarmArmed;
        $previousHandler = pcntl_signal_get_handler(\SIGALRM);
        $previousAsync = pcntl_async_signals(true);
        $started = (int) hrtime(true);

        $this->alarmArmed = true;
        pcntl_signal(\SIGALRM, function () use ($limit): void {
            // Disarmed before cleanup, so a late alarm cannot abort the finally block
            if ($this->alarmArmed) {
                throw TimeoutException::exceeded($limit, $this->config->message);
            }
        });
        pcntl_alarm(max(1, (int) ceil($limit)));

        try {
            return $operation();
        } finally {
            $this->alarmArmed = $wasArmed;
            pcntl_alarm(0);
            pcntl_signal(\SIGALRM, $previousHandler);
            pcntl_async_signals($previousAsync);

            if ($outerAlarm > 0) {
                pcntl_alarm(max(1, $outerAlarm - intdiv((int) hrtime(true) - $started, 1_000_000_000)));
            }
        }
    }
}
