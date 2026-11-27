<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * Async runtime abstraction.
 *
 * Detects and exposes capabilities of the underlying async runtime
 * (Swoole, RoadRunner, Revolt, native). Allows ecosystem components
 * to adapt behavior without hard-coupling to a specific extension.
 *
 * Time unit convention: this contract uses `int $milliseconds` for
 * consistency with runtime APIs (Swoole\Coroutine::sleep() uses ms,
 * usleep() uses µs). Higher-level abstractions (EventLoop, Async)
 * use `float $seconds` following PHP/Revolt conventions. Callers
 * bridging between layers should convert: `$ms = (int)($seconds * 1000)`.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): runtime selection does not
 * affect business logic.
 *
 * Preconditions: times are in milliseconds and cancel() takes an id returned
 * by delay(). Ask the supports*() queries before relying on coroutines,
 * signals or timers: a runtime without a loop may run delay() inline after
 * blocking, as NativeRuntime does.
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
 *     use KaririCode\AsyncPrimitives\EventLoop\RuntimeRegistry;
 *
 *     $runtime = (new RuntimeRegistry())->detect();
 *     if ($runtime->supportsTimers()) {
 *         $timer = $runtime->delay(500, static fn () => error_log('half a second later'));
 *     }
 *
 * @since 4.0.0
 */
interface AsyncRuntime
{
    public string $name { get; }

    public function isAvailable(): bool;

    public function supportsCoroutines(): bool;

    public function supportsSignals(): bool;

    public function supportsTimers(): bool;

    /**
     * Non-blocking sleep.
     *
     * Uses coroutine-aware sleep when available, falls back
     * to usleep() in synchronous contexts.
     *
     * @param int $milliseconds Duration to sleep
     */
    public function sleep(int $milliseconds): void;

    /**
     * Schedule a callback after a delay.
     *
     * @param int      $milliseconds Delay before execution
     * @param callable $callback     Callback to execute
     *
     * @return string|int Timer identifier for cancellation
     */
    public function delay(int $milliseconds, callable $callback): string|int;

    /**
     * Cancel a previously scheduled timer.
     *
     * @param string|int $timerId Timer identifier from delay()
     */
    public function cancel(string|int $timerId): void;
}
