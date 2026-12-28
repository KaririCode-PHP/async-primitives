<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\EventLoop;

use KaririCode\AsyncPrimitives\Contract\AsyncRuntime;

/**
 * The runtime of plain PHP, without a loop or coroutines: it waits with
 * time_nanosleep() and runs a timer inline once its delay has passed. Always
 * available, so RuntimeRegistry falls back to it.
 *
 * Preconditions: sleep() and delay() block the whole process, in
 * milliseconds, and a time of 0 or less does not wait; delay() runs the
 * callback inline after the wait, and cancel() can stop it only from a
 * signal handler that runs during that wait.
 *
 * Thread-safety: process-wide by nature: there is no loop to share; its
 * pending-timer bookkeeping lives in the instance.
 *
 * Side effects: sleep() and delay() block the process with time_nanosleep(); delay()
 * then runs the callback inline — without a loop there is nothing to defer
 * to — unless a signal handler cancelled it meanwhile.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\EventLoop\NativeRuntime;
 *
 * $runtime = new NativeRuntime();
 * $started = hrtime(true);
 * $runtime->sleep(20);   // blocks the process: there is no loop to yield to
 *
 * assert((hrtime(true) - $started) / 1e6 >= 19.0);
 * assert($runtime->name === 'native' && !$runtime->supportsCoroutines());
 * ```
 *
 * References: ADR-003 (Position in the dependency graph); ADR-004 (Contract
 * Retry Policy); PHP manual, time_nanosleep().
 *
 * @see https://www.php.net/manual/en/function.time-nanosleep.php
 *
 * @since 4.0.0
 *
 * @api
 */
final class NativeRuntime implements AsyncRuntime
{
    private int $timerCounter = 0;

    /** @var array<int, int> Timers whose delay is running: id => id */
    private array $pendingTimers = [];

    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }

    #[\Override]
    public function supportsCoroutines(): bool
    {
        return false;
    }

    #[\Override]
    public function supportsSignals(): bool
    {
        return \function_exists('pcntl_signal');
    }

    #[\Override]
    public function supportsTimers(): bool
    {
        return true;
    }

    #[\Override]
    public function sleep(int $milliseconds): void
    {
        if ($milliseconds > 0) {
            // Not usleep(): it keeps 32 bits of microseconds, so a wait above 71 minutes would wrap around
            time_nanosleep(intdiv($milliseconds, 1_000), $milliseconds % 1_000 * 1_000_000);
        }
    }

    #[\Override]
    public function delay(int $milliseconds, callable $callback): int
    {
        $id = ++$this->timerCounter;
        $this->pendingTimers[$id] = $id;

        // Without a loop there is nothing to defer to: wait, then run inline
        $this->sleep($milliseconds);

        // A signal handler may cancel the timer while time_nanosleep() is blocked
        if (isset($this->pendingTimers[$id])) {
            unset($this->pendingTimers[$id]);
            $callback();
        }

        return $id;
    }

    /**
     * Cancel a timer whose delay is still running; only a signal handler
     * can call this in time, since delay() blocks until the callback runs.
     */
    #[\Override]
    public function cancel(string|int $timerId): void
    {
        unset($this->pendingTimers[(int) $timerId]);
    }

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored; Psalm 6 reads a virtual hooked property as one the constructor must set (E-077) */
    public string $name {
        get => 'native';
    }
}
