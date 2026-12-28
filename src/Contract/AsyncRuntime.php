<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * The async runtime a process runs on (a coroutine extension, an event loop
 * or plain PHP), seen through the few operations the ecosystem needs from
 * it: sleeping, one-shot timers and capability queries. Components adapt to
 * the runtime instead of depending on a specific extension.
 *
 * Times are whole milliseconds here; kariricode/eventloop and
 * kariricode/async work in float seconds and convert at their boundary.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): runtime selection does not affect
 * business logic.
 *
 * Preconditions: times are in milliseconds, and a negative time means no
 * wait; cancel() takes an id returned by delay(). Ask the supports*()
 * queries before relying on coroutines, signals or timers: a runtime without
 * a loop may run delay() inline after blocking, as NativeRuntime does.
 *
 * Thread-safety: one runtime per process: it wraps process-level facilities
 * (timers, signals).
 *
 * Side effects: sleep() suspends or blocks the caller for the given time;
 * delay() schedules a callback on the runtime's timers and cancel() removes
 * it. The capability queries have none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\EventLoop\RuntimeRegistry;
 *
 * $runtime = new RuntimeRegistry()->detect();
 * $refreshed = false;
 *
 * if ($runtime->supportsTimers()) {
 *     // plain PHP has no loop: delay() waits the 10 ms and runs the callback before returning
 *     $runtime->delay(10, static function () use (&$refreshed): void {
 *         $refreshed = true;
 *     });
 * }
 *
 * assert($refreshed);
 * ```
 *
 * References: ADR-003 (the runtime contract sits below the event loop);
 * PHP manual, time_nanosleep() and Fibers.
 *
 * @see https://www.php.net/manual/en/language.fibers.php
 *
 * @since 4.0.0
 *
 * @api
 */
interface AsyncRuntime
{
    /** Short lowercase name of the runtime, such as "native". */
    public string $name { get; }

    public function isAvailable(): bool;

    public function supportsCoroutines(): bool;

    public function supportsSignals(): bool;

    public function supportsTimers(): bool;

    /**
     * Suspend the current coroutine, or block the process when there is no
     * coroutine to suspend.
     *
     * @param int $milliseconds Duration to sleep; 0 or less returns at once
     */
    public function sleep(int $milliseconds): void;

    /**
     * Run a callback once, after a delay.
     *
     * @param int             $milliseconds Delay before execution; 0 or less runs it as soon as possible
     * @param callable(): mixed $callback     Callback to execute
     *
     * @return string|int Timer identifier for cancel()
     */
    public function delay(int $milliseconds, callable $callback): string|int;

    /**
     * Cancel a timer that has not fired yet; an unknown or fired id is
     * ignored.
     *
     * @param string|int $timerId Timer identifier from delay()
     */
    public function cancel(string|int $timerId): void;
}
