<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\EventLoop;

use KaririCode\AsyncPrimitives\Contract\AsyncRuntime;

/**
 * Synchronous (native) PHP runtime fallback.
 *
 * Uses usleep() for delays and requires ext-pcntl for signals.
 * Always available regardless of async extensions.
 *
 * Preconditions: sleep() and delay() block the whole process, in
 * milliseconds; delay() runs the callback inline after the wait, and
 * cancel() can stop it only from a signal handler that interrupts that wait.
 *
 * Thread-safety: process-wide by nature: there is no loop to share; its
 * pending-timer bookkeeping lives in the instance.
 *
 * Side effects: sleep() and delay() block the process with usleep(); delay()
 * then runs the callback inline — without a loop there is nothing to defer
 * to — unless a signal handler cancelled it meanwhile.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\EventLoop\NativeRuntime;
 *
 *     $runtime = new NativeRuntime();
 *     $runtime->sleep(250); // blocks the process for 250 ms: there is no loop to yield to
 *
 * @since 4.0.0
 */
final class NativeRuntime implements AsyncRuntime
{
    private int $timerCounter = 0;

    /** @var array<int, callable> */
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
        usleep($milliseconds * 1_000);
    }

    #[\Override]
    public function delay(int $milliseconds, callable $callback): int
    {
        $id = ++$this->timerCounter;
        $this->pendingTimers[$id] = $callback;

        // Native PHP cannot schedule a true deferred callback without
        // an event loop, so we execute synchronously after sleeping.
        usleep($milliseconds * 1_000);

        // A signal handler may cancel the timer while usleep() is blocked
        if ($this->isPending($id)) {
            unset($this->pendingTimers[$id]);
            $callback();
        }

        return $id;
    }

    /**
     * Cancel a previously scheduled timer.
     *
     * In native (non-coroutine) PHP this is a no-op: delay() executes
     * synchronously, so the callback has already fired by the time a
     * caller could invoke cancel(). Present for AsyncRuntime contract
     * compliance and correctness under coroutine runtimes.
     */
    #[\Override]
    public function cancel(string|int $timerId): void
    {
        unset($this->pendingTimers[(int) $timerId]);
    }

    private function isPending(int $id): bool
    {
        return isset($this->pendingTimers[$id]);
    }

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored */
    public string $name {
        get => 'native';
    }
}
