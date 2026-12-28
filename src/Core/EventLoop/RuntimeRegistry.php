<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\EventLoop;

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
 * ```php
 * use KaririCode\AsyncPrimitives\Core\EventLoop\RuntimeRegistry;
 *
 * $registry = new RuntimeRegistry();   // pass adapters for other runtimes, the preferred one first
 *
 * assert($registry->detect()->name === 'native');
 * assert($registry->capabilities()['timers'] === true);
 * assert($registry->capabilities()['coroutines'] === false);
 * ```
 *
 * References: ADR-003 (Position in the dependency graph); KaririCode Spec
 * V4.3.3 §12.
 *
 * @see https://www.php.net/manual/en/language.fibers.php
 *
 * @since 4.1.0
 *
 * @api
 */
final class RuntimeRegistry
{
    /** @var array<array-key, AsyncRuntime> In the order given */
    private readonly array $candidates;

    private ?AsyncRuntime $detected = null;

    public function __construct(AsyncRuntime ...$candidates)
    {
        $this->candidates = $candidates;
    }

    public function detect(): AsyncRuntime
    {
        return $this->detected ??= $this->firstAvailable();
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

    private function firstAvailable(): AsyncRuntime
    {
        foreach ($this->candidates as $candidate) {
            if ($candidate->isAvailable()) {
                return $candidate;
            }
        }

        return new NativeRuntime();
    }
}
