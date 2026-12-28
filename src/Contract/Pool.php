<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * Lends reusable resources (database connections, Redis clients, gRPC
 * channels) to one borrower at a time and takes them back, so a process
 * opens a bounded number of them instead of one per use.
 *
 * Lifecycle:
 *
 *     factory ─→ on loan ─release(), reset()─→ idle ─acquire()─→ on loan
 *                   │                           │
 *                   │ destroy(), or reset()     │ idle too long, or
 *                   │ throws                    │ unhealthy
 *                   └──────────→ closed ←───────┘
 *
 * Preconditions: acquire() does not wait: at the maximum it fails with
 * PoolExhaustedException. release() and destroy() ignore a resource that is
 * not on loan from this pool, so a second release() of the same resource is
 * harmless. Nothing is acquired after close().
 *
 * Thread-safety: a pool belongs to one process: share it among that
 * process's fibers, never across processes; a resource has one borrower at a
 * time.
 *
 * Side effects: acquire() may build a resource through the factory and
 * closes the idle ones it discards; release() resets the resource before it
 * becomes idle; destroy() and close() close resources.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Contract\PoolableResource;
 * use KaririCode\AsyncPrimitives\Core\Pool\GenericPool;
 * use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
 *
 * $pool = new GenericPool(static fn (): PoolableResource => new class implements PoolableResource {
 *     public string $id = 'redis-1';
 *     public function isHealthy(): bool
 *     {
 *         return true;
 *     }
 *     public function reset(): void {}
 *     public function close(): void {}
 * }, new PoolConfiguration(minSize: 0, maxSize: 5));
 *
 * $connection = $pool->acquire();
 * try {
 *     assert($pool->activeCount === 1);
 * } finally {
 *     $pool->release($connection);
 * }
 *
 * assert($pool->activeCount === 0 && $pool->idleCount === 1);
 * assert($pool->acquire() === $connection);
 * ```
 *
 * References: ADR-010 (Pool lending rules); Apache Commons Pool and
 * HikariCP, whose idle-timeout semantics this follows.
 *
 * @see https://github.com/brettwooldridge/HikariCP
 *
 * @since 4.0.0
 *
 * @template TResource of PoolableResource
 *
 * @api
 */
interface Pool
{
    /**
     * Lend an idle resource, or a new one while the pool is below its
     * maximum.
     *
     * @return TResource
     *
     * @throws \KaririCode\AsyncPrimitives\Exception\PoolExhaustedException
     */
    public function acquire(): PoolableResource;

    /**
     * Take a resource back: it is reset and becomes idle, or is closed when
     * reset() fails.
     *
     * @param TResource $resource
     */
    public function release(PoolableResource $resource): void;

    /**
     * Close a resource on loan instead of taking it back.
     *
     * @param TResource $resource
     */
    public function destroy(PoolableResource $resource): void;

    /** Resources on loan plus idle ones. */
    public int $size { get; }

    public int $idleCount { get; }

    public int $activeCount { get; }

    /**
     * Close every resource, on loan or idle.
     */
    public function close(): void;
}
