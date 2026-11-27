<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Process;

/**
 * Cooperative shutdown flag checked by long-running workers.
 *
 * Registers SIGTERM and SIGINT handlers that flip a boolean flag.
 * Workers poll isShutdownRequested() in their main loop to exit
 * gracefully after completing the current unit of work.
 *
 * Preconditions: needs ext-pcntl; it listens for SIGTERM and SIGINT, and
 * isShutdownRequested() dispatches pending signals first, so call it between
 * units of work.
 *
 * Thread-safety: signal handlers are process-wide: one instance per process.
 *
 * Side effects: registers SIGTERM and SIGINT listeners through its
 * SignalHandler (process-wide pcntl handlers); isShutdownRequested()
 * dispatches pending signals first.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Process\GracefulShutdown;
 *
 *     $shutdown = new GracefulShutdown(); // listens for SIGTERM and SIGINT
 *     while (!$shutdown->isShutdownRequested()) {
 *         $worker->processOne();
 *     }
 *
 * @since 4.0.0
 */
final class GracefulShutdown
{
    private bool $shutdownRequested = false;

    public function __construct(?SignalHandler $signalHandler = null)
    {
        if (!\function_exists('pcntl_signal')) {
            return;
        }

        $handler = $signalHandler ?? new SignalHandler();

        $handler
            ->on(SIGTERM, function (int $signal): void {
                $this->shutdownRequested = true;
            })
            ->on(SIGINT, function (int $signal): void {
                $this->shutdownRequested = true;
            });
    }

    public function isShutdownRequested(): bool
    {
        // Dispatch pending signals before checking the flag
        if (\function_exists('pcntl_signal_dispatch')) {
            pcntl_signal_dispatch();
        }

        return $this->shutdownRequested;
    }

    /**
     * Programmatic shutdown trigger (e.g., max iterations reached).
     */
    public function requestShutdown(): void
    {
        $this->shutdownRequested = true;
    }
}
