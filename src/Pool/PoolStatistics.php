<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Pool;

/**
 * Pool runtime statistics.
 *
 * Uses PHP 8.4 asymmetric visibility so the pool can mutate counters
 * while external consumers see them as read-only.
 *
 * ARFA 1.3 E-002: final class + private(set) instead of readonly class,
 * because property hooks cannot coexist with readonly properties.
 *
 * Preconditions: the counters only grow, fed by the pool's own events (the
 * record*() methods are internal); successRate is derived from them.
 *
 * Thread-safety: updated by its pool, in the pool's process; read it there.
 *
 * References: ADR-002 (readonly vs final class + private(set)).
 *
 * Example:
 *
 *     $stats = $pool->statistics;
 *     printf("%d acquisitions, %d resources created\n", $stats->totalAcquisitions, $stats->totalCreated);
 *
 * @since 4.0.0
 */
final class PoolStatistics
{
    public private(set) int $totalAcquisitions = 0;
    public private(set) int $totalReleases = 0;
    public private(set) int $totalCreated = 0;
    public private(set) int $totalDestroyed = 0;
    public private(set) int $healthCheckFailures = 0;
    public private(set) int $exhaustionEvents = 0;

    /** Acquisition success rate (0.0–1.0). */
    public float $successRate {
        get {
            if ($this->totalAcquisitions === 0) {
                return 1.0;
            }

            return 1.0 - ($this->exhaustionEvents / $this->totalAcquisitions);
        }
    }

    // ── Internal Mutators ────────────────────────────────────────────────

    /** @internal */
    public function recordAcquisition(): void
    {
        ++$this->totalAcquisitions;
    }

    /** @internal */
    public function recordRelease(): void
    {
        ++$this->totalReleases;
    }

    /** @internal */
    public function recordCreation(): void
    {
        ++$this->totalCreated;
    }

    /** @internal */
    public function recordDestruction(): void
    {
        ++$this->totalDestroyed;
    }

    /** @internal */
    public function recordHealthCheckFailure(): void
    {
        ++$this->healthCheckFailures;
    }

    /** @internal */
    public function recordExhaustion(): void
    {
        ++$this->exhaustionEvents;
    }
}
