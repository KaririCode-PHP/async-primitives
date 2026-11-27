<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\EventLoop;

use KaririCode\AsyncPrimitives\Contract\AsyncRuntime;

/**
 * Picks the async runtime this process runs on: the first available
 * candidate, or the native runtime, which is always available.
 *
 * An instance holds its candidates and its detection, so two registries
 * never share a decision (Spec V4.3.3 §12: no mutable static state). Build
 * one per composition root; to force a runtime, pass it where a runtime is
 * expected (WorkerRunner accepts one) instead of overriding a global.
 *
 * Preconditions: candidates are tried in the order given and the first
 * available one is kept for the instance's lifetime — a runtime that becomes
 * available later is not seen; with no candidate available, the native
 * runtime is used.
 *
 * Thread-safety: detection runs once per instance; candidates are fixed at
 * construction.
 *
 * Side effects: none beyond calling the candidates' isAvailable().
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\EventLoop\RuntimeRegistry;
 *
 *     $registry = new RuntimeRegistry($swooleRuntime); // the first available candidate wins, else native
 *     printf("running on %s\n", $registry->detect()->name);
 *
 * @since 4.1.0
 */
final class RuntimeRegistry
{
    /** @var list<AsyncRuntime> */
    private readonly array $candidates;

    private ?AsyncRuntime $detected = null;

    public function __construct(AsyncRuntime ...$candidates)
    {
        $this->candidates = array_values($candidates);
    }

    public function detect(): AsyncRuntime
    {
        if ($this->detected === null) {
            /** @var AsyncRuntime|null $available */
            $available = array_find(
                $this->candidates,
                static fn(AsyncRuntime $runtime): bool => $runtime->isAvailable(),
            );
            $this->detected = $available ?? new NativeRuntime();
        }

        return $this->detected;
    }

    /** @return array{name: string, coroutines: bool, signals: bool, timers: bool} */
    public function capabilities(): array
    {
        $runtime = $this->detect();

        return [
            'name' => $runtime->name,
            'coroutines' => $runtime->supportsCoroutines(),
            'signals' => $runtime->supportsSignals(),
            'timers' => $runtime->supportsTimers(),
        ];
    }
}
