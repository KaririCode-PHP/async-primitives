<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * Resource managed by a Pool.
 *
 * Every pooled resource must expose lifecycle hooks so the pool
 * can validate, reset, and destroy it transparently.
 *
 * Preconditions: reset() must leave the resource as a new borrower expects
 * it (no open transaction, no session state); isHealthy() must be cheap and
 * change nothing; close() runs once, when the pool discards the resource.
 *
 * Thread-safety: one borrower at a time: the pool hands the resource to no
 * one else until it is released.
 *
 * Side effects: reset() and close() act on the underlying resource (a
 * connection, a handle); isHealthy() only inspects it.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Contract\PoolableResource;
 *
 *     final class DatabaseConnection implements PoolableResource
 *     {
 *         public function __construct(public readonly string $id, private \PDO $pdo) {}
 *
 *         public function isHealthy(): bool
 *         {
 *             return $this->pdo->query('SELECT 1') !== false;
 *         }
 *
 *         public function reset(): void
 *         {
 *             if ($this->pdo->inTransaction()) {
 *                 $this->pdo->rollBack(); // nothing of the last borrower survives
 *             }
 *         }
 *
 *         public function close(): void {}
 *     }
 *
 * @since 4.0.0
 */
interface PoolableResource
{
    /**
     * Whether the resource is still usable.
     */
    public function isHealthy(): bool;

    /**
     * Reset the resource to a clean state for reuse.
     */
    public function reset(): void;

    /**
     * Release any underlying system resource.
     */
    public function close(): void;

    public string $id { get; }
}
