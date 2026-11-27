<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Process;

use KaririCode\AsyncPrimitives\Exception\ProcessSignalException;

/**
 * POSIX signal handler with composable listener registration.
 *
 * Requires ext-pcntl; degrades gracefully when unavailable.
 *
 * Preconditions: needs ext-pcntl (ProcessSignalException otherwise). It
 * turns on asynchronous signals for the whole process, and listeners run in
 * the middle of whatever code is executing — keep them to setting flags.
 *
 * Thread-safety: one handler per process: installing a listener replaces any
 * other pcntl handler for that signal.
 *
 * Side effects: installs a process-wide pcntl handler for each signal it is
 * given and turns on asynchronous signal delivery; listeners run inside the
 * signal handler.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Process\SignalHandler;
 *
 *     (new SignalHandler())
 *         ->on(SIGHUP, static fn () => $config->reload())
 *         ->on(SIGUSR1, static fn () => $logger->info('alive'));
 *
 * @since 4.0.0
 */
final class SignalHandler
{
    /** @var array<int, list<callable(int): void>> */
    private array $listeners = [];

    private bool $registered = false;

    /**
     * Register a listener for a POSIX signal.
     *
     * Multiple listeners per signal are supported and called in
     * registration order.
     *
     * @param int                  $signal   SIGTERM, SIGINT, SIGHUP, etc.
     * @param callable(int): void  $listener Receives the signal number
     *
     * @throws ProcessSignalException When ext-pcntl is unavailable
     */
    public function on(int $signal, callable $listener): self
    {
        if (!\function_exists('pcntl_signal')) {
            throw ProcessSignalException::registrationFailed($signal, 'ext-pcntl is not available');
        }

        $this->listeners[$signal][] = $listener;

        if (!$this->registered) {
            $this->installDispatching();
        }

        pcntl_signal($signal, function (int $signo): void {
            $this->dispatch($signo);
        });

        return $this;
    }

    /**
     * Dispatch a signal to all registered listeners.
     */
    private function dispatch(int $signal): void
    {
        foreach ($this->listeners[$signal] ?? [] as $listener) {
            $listener($signal);
        }
    }

    /**
     * Enable async signal dispatching via pcntl_async_signals().
     */
    private function installDispatching(): void
    {
        if (\function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
        }

        $this->registered = true;
    }
}
