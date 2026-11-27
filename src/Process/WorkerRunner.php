<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Process;

use KaririCode\AsyncPrimitives\Contract\AsyncRuntime;
use KaririCode\AsyncPrimitives\EventLoop\RuntimeRegistry;
use KaririCode\AsyncPrimitives\Monitor\ThroughputCalculator;

/**
 * Generic long-running worker loop with signal-aware shutdown.
 *
 * Wraps the boilerplate of a daemon-style PHP process: loop, sleep,
 * signal dispatch, metrics, and max-iteration guard.
 *
 * ARFA 1.3 P3 (Adaptive Context Awareness): adapts sleep interval
 * based on idle detection.
 *
 * Preconditions: run() blocks; the tick receives the iteration number and
 * returns false to stop; sleepMs is in milliseconds and maxIterations: 0
 * means no limit; SIGTERM or SIGINT stops it between ticks.
 *
 * Thread-safety: one run() at a time per instance; while it runs, it owns
 * the process's shutdown signals.
 *
 * Side effects: run() blocks, calling the tick in a loop and pausing between
 * iterations through the runtime, until requestShutdown() or a shutdown
 * signal stops it.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Process\WorkerRunner;
 *
 *     $runner = new WorkerRunner(sleepMs: 100, maxIterations: 10_000);
 *     $runner->run(static function (int $iteration) use ($queue): bool {
 *         $queue->processNext();
 *
 *         return true; // false stops the runner
 *     });
 *     printf("%.1f ticks/s\n", $runner->throughput->opsPerSecond());
 *
 * @since 4.0.0
 */
final class WorkerRunner
{
    private readonly AsyncRuntime $runtime;
    private readonly GracefulShutdown $shutdown;

    public readonly ThroughputCalculator $throughput;

    public private(set) int $iterations = 0;

    public function __construct(
        private readonly int $sleepMs = 100,
        private readonly int $maxIterations = 0,
        ?AsyncRuntime $runtime = null,
        ?GracefulShutdown $shutdown = null,
    ) {
        $this->runtime = $runtime ?? (new RuntimeRegistry())->detect();
        $this->shutdown = $shutdown ?? new GracefulShutdown();
        $this->throughput = new ThroughputCalculator();
    }

    /**
     * Run a callback in a loop until shutdown is requested or
     * the iteration limit is reached.
     *
     * The callback receives the current iteration number (1-based).
     * Returning false from the callback requests an immediate stop.
     *
     * @param callable(int): bool $tick Called once per iteration
     */
    public function run(callable $tick): void
    {
        while (!$this->shutdown->isShutdownRequested()) {
            ++$this->iterations;

            $continue = $tick($this->iterations);
            $this->throughput->record();

            if ($continue === false) {
                break;
            }

            if ($this->maxIterations > 0 && $this->iterations >= $this->maxIterations) {
                break;
            }

            $this->runtime->sleep($this->sleepMs);
        }
    }

    public function requestShutdown(): void
    {
        $this->shutdown->requestShutdown();
    }
}
