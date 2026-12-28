<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Pool;

/**
 * Counters of what a GenericPool did — acquisitions, releases, resources
 * created and closed, idle evictions, failed health checks, exhaustion —
 * readable by anyone and written only by the pool.
 *
 * PHP 8.4 asymmetric visibility (public private(set)) keeps the counters
 * read-only outside; a readonly class cannot carry the successRate hook
 * (ARFA 1.3 E-002).
 *
 * Preconditions: the counters only grow, fed by the pool's own events (the
 * record*() methods are internal); successRate is derived from them.
 *
 * Thread-safety: updated by its pool, in the pool's process; read it there.
 *
 * Side effects: the record*() methods increment a counter.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Contract\PoolableResource;
 * use KaririCode\AsyncPrimitives\Core\Pool\GenericPool;
 * use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
 *
 * $pool = new GenericPool(static fn (): PoolableResource => new class implements PoolableResource {
 *     public string $id = 'grpc-1';
 *     public function isHealthy(): bool
 *     {
 *         return true;
 *     }
 *     public function reset(): void {}
 *     public function close(): void {}
 * }, new PoolConfiguration(minSize: 0, maxSize: 1));
 *
 * $pool->release($pool->acquire());
 * $pool->release($pool->acquire());
 *
 * assert($pool->statistics->totalAcquisitions === 2);
 * assert($pool->statistics->totalCreated === 1);
 * assert($pool->statistics->successRate === 1.0);
 * ```
 *
 * References: ADR-002 (readonly vs final class + private(set)); ADR-010
 * (Pool lending rules).
 *
 * @see https://wiki.php.net/rfc/asymmetric-visibility-v2
 *
 * @since 4.0.0
 *
 * @api
 */
final class PoolStatistics
{
    public private(set) int $totalAcquisitions = 0;
    public private(set) int $totalReleases = 0;
    public private(set) int $totalCreated = 0;
    public private(set) int $totalDestroyed = 0;
    public private(set) int $healthCheckFailures = 0;
    public private(set) int $idleEvictions = 0;
    public private(set) int $exhaustionEvents = 0;

    /** Acquisition success rate (0.0–1.0). */
    public float $successRate {
        get {
            if ($this->totalAcquisitions === 0) {
                return 1.0;
            }

            return 1.0 - ((float) $this->exhaustionEvents / (float) $this->totalAcquisitions);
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
    public function recordIdleEviction(): void
    {
        ++$this->idleEvictions;
    }

    /** @internal */
    public function recordExhaustion(): void
    {
        ++$this->exhaustionEvents;
    }
}
