<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Process;

/**
 * A stop flag for long-running workers, raised by SIGTERM or SIGINT (what a
 * supervisor or Kubernetes sends before killing the process) or by
 * requestShutdown(); the worker finishes the current unit of work and
 * leaves its loop.
 *
 * Preconditions: without ext-pcntl no signal is caught and only
 * requestShutdown() raises the flag. isShutdownRequested() dispatches
 * pending signals first, so call it between units of work.
 *
 * Thread-safety: signal handlers are process-wide: one instance per process.
 *
 * Side effects: registers SIGTERM and SIGINT listeners through its
 * SignalHandler (process-wide pcntl handlers); isShutdownRequested()
 * dispatches pending signals first.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Process\GracefulShutdown;
 *
 * $shutdown = new GracefulShutdown();   // listens for SIGTERM and SIGINT, with ext-pcntl
 * $processed = [];
 *
 * foreach (['order-1', 'order-2', 'order-3'] as $order) {
 *     if ($shutdown->isShutdownRequested()) {
 *         break;
 *     }
 *     $processed[] = $order;
 *     $shutdown->requestShutdown();   // what a SIGTERM during this order would do
 * }
 *
 * assert($processed === ['order-1']);
 * ```
 *
 * References: GNU C Library manual, "Termination Signals"; Kubernetes, "Pod
 * Lifecycle: termination of Pods".
 *
 * @see https://kubernetes.io/docs/concepts/workloads/pods/pod-lifecycle/#pod-termination
 *
 * @since 4.0.0
 *
 * @api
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
        $raise = function (): void {
            $this->shutdownRequested = true;
        };

        $handler->on(\SIGTERM, $raise)->on(\SIGINT, $raise);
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
