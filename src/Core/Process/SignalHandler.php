<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Process;

use KaririCode\AsyncPrimitives\Exception\ProcessSignalException;

/**
 * Lets several listeners share a POSIX signal: the first on() for a signal
 * installs one pcntl handler, and every listener registered for it runs, in
 * registration order, when it arrives.
 *
 * Preconditions: needs ext-pcntl; SIGKILL and SIGSTOP cannot be caught, and
 * a number outside the platform's range is no signal — on() refuses all
 * three with ProcessSignalException (1400) instead of letting PHP end the
 * process. Listeners run in the middle of whatever code is executing (async
 * signals), so keep them to setting flags.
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
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Process\SignalHandler;
 *
 * $heard = [];
 * new SignalHandler()
 *     ->on(SIGUSR1, static function () use (&$heard): void {
 *         $heard[] = 'reload';
 *     })
 *     ->on(SIGUSR1, static function () use (&$heard): void {
 *         $heard[] = 'log';
 *     });
 *
 * posix_kill(posix_getpid(), SIGUSR1);
 * pcntl_signal_dispatch();
 *
 * assert($heard === ['reload', 'log']);
 * ```
 *
 * References: ADR-007 (Exceptions and the AP code block); PHP manual,
 * pcntl_signal() and pcntl_async_signals(); signal(7).
 *
 * @see https://www.php.net/manual/en/function.pcntl-signal.php
 *
 * @since 4.0.0
 *
 * @api
 */
final class SignalHandler
{
    /** @var array<int, list<callable(int): void>> */
    private array $listeners = [];

    /**
     * Register a listener for a POSIX signal.
     *
     * @param int                 $signal   SIGTERM, SIGINT, SIGHUP, etc.
     * @param callable(int): void $listener Receives the signal number
     *
     * @throws ProcessSignalException When ext-pcntl is unavailable or the signal cannot be caught
     */
    public function on(int $signal, callable $listener): self
    {
        if (!\function_exists('pcntl_signal')) {
            throw ProcessSignalException::pcntlUnavailable($signal);
        }

        if (!isset($this->listeners[$signal])) {
            $this->install($signal);
        }

        $this->listeners[$signal][] = $listener;

        return $this;
    }

    private function install(int $signal): void
    {
        // PHP ends the process with a fatal error rather than report these two
        if ($signal === \SIGKILL || $signal === \SIGSTOP) {
            throw ProcessSignalException::uncatchable($signal);
        }

        try {
            $installed = pcntl_signal($signal, $this->dispatch(...));
        } catch (\ValueError) {
            throw ProcessSignalException::notASignal($signal);
        }

        if (!$installed) {
            throw ProcessSignalException::refused($signal);
        }

        pcntl_async_signals(true);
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
}
