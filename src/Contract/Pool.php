<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * Generic resource pool.
 *
 * Manages reusable resources (DB connections, Redis clients, gRPC channels,
 * WebSocket connections) with health checking and adaptive sizing.
 *
 * Lifecycle: [Idle] → acquire() → [In Use] → release() → [Idle]
 *              ↓                                            ↓
 *           timeout                                    health check
 *              ↓                                            ↓
 *          [Removed] ← destroy() ← [Unhealthy]
 *
 * Preconditions: acquire() may fail with PoolExhaustedException when the
 * pool is at its maximum; release() and destroy() take resources this pool
 * handed out, once each; nothing is acquired after close().
 *
 * Thread-safety: a pool belongs to one process: share it among that
 * process's fibers, never across processes; a resource has one borrower at a
 * time.
 *
 * Side effects: acquire() may build a resource through the factory;
 * release() resets it and returns it to the idle set; destroy() and close()
 * close resources.
 *
 * Example:
 *
 *     $connection = $pool->acquire();
 *     try {
 *         $connection->query('SELECT 1');
 *     } finally {
 *         $pool->release($connection); // reset() and back to the idle set
 *     }
 *
 * @since 4.0.0
 *
 * @template TResource of PoolableResource
 */
interface Pool
{
    /**
     * Acquire a resource from the pool.
     *
     * Returns an idle resource if available, or creates a new one
     * if the pool has not reached capacity.
     *
     * @return TResource
     *
     * @throws \KaririCode\AsyncPrimitives\Exception\PoolExhaustedException
     */
    public function acquire(): PoolableResource;

    /**
     * Release a resource back to the pool for reuse.
     *
     * @param TResource $resource
     */
    public function release(PoolableResource $resource): void;

    /**
     * Permanently remove a resource from the pool.
     *
     * @param TResource $resource
     */
    public function destroy(PoolableResource $resource): void;

    public int $size { get; }

    public int $idleCount { get; }

    public int $activeCount { get; }

    /**
     * Close all resources and shut down the pool.
     */
    public function close(): void;
}
