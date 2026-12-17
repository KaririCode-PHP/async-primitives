<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Process;

use KaririCode\AsyncPrimitives\Contract\AsyncRuntime;
use KaririCode\AsyncPrimitives\Core\EventLoop\RuntimeRegistry;
use KaririCode\AsyncPrimitives\Core\Monitor\ThroughputCalculator;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;

/**
 * The loop of a daemon-style PHP process: call the tick, pause, repeat,
 * until the tick returns false, the iteration limit is reached or a
 * shutdown is requested (SIGTERM, SIGINT or requestShutdown()), and count
 * the ticks per second.
 *
 * Preconditions: run() blocks; the tick receives the iteration number and
 * returns false to stop; sleepMs (milliseconds) and maxIterations are 0 or
 * more (InvalidConfigurationException 1450 otherwise), and maxIterations: 0
 * means no limit. A shutdown is seen between ticks, never inside one.
 *
 * Thread-safety: one run() at a time per instance; its GracefulShutdown owns
 * the process's SIGTERM and SIGINT from construction.
 *
 * Side effects: run() blocks, calling the tick in a loop and pausing between
 * iterations through the runtime, until requestShutdown() or a shutdown
 * signal stops it.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Core\Process\WorkerRunner;
 *
 *     $runner = new WorkerRunner(sleepMs: 100, maxIterations: 10_000);
 *     $runner->run(static function (int $iteration) use ($queue): bool {
 *         $queue->processNext();
 *
 *         return true; // false stops the runner
 *     });
 *     printf("%.1f ticks/s\n", $runner->throughput->opsPerSecond());
 *
 * References: ADR-003 (Position in the dependency graph); Kubernetes, "Pod
 * Lifecycle: termination of Pods".
 *
 * @see https://kubernetes.io/docs/concepts/workloads/pods/pod-lifecycle/#pod-termination
 *
 * @since 4.0.0
 *
 * @api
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
        match (true) {
            $sleepMs < 0 => throw InvalidConfigurationException::invalidValue('sleepMs', 'must be >= 0'),
            $maxIterations < 0 => throw InvalidConfigurationException::invalidValue('maxIterations', 'must be >= 0 (0 means no limit)'),
            default => null,
        };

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

            if ($continue === false || ($this->maxIterations > 0 && $this->iterations >= $this->maxIterations)) {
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
