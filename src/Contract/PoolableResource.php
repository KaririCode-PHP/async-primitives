<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * A resource a Pool can lend: it says whether it still works, clears what a
 * borrower left behind and releases what it holds when discarded.
 *
 * Preconditions: reset() must leave the resource as a new borrower expects
 * it (no open transaction, no session state) and throw when it cannot, so
 * the pool closes it; isHealthy() must be cheap and change nothing; close()
 * runs once, when the pool discards the resource. $id names the resource in
 * logs; the pool tracks resources by object identity, not by $id.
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
 * References: ADR-010 (Pool lending rules).
 *
 * @see https://commons.apache.org/proper/commons-pool/
 *
 * @since 4.0.0
 *
 * @api
 */
interface PoolableResource
{
    /**
     * Whether the resource is still usable.
     */
    public function isHealthy(): bool;

    /**
     * Clear what the last borrower left behind; throw when that fails.
     */
    public function reset(): void;

    /**
     * Release any underlying system resource.
     */
    public function close(): void;

    public string $id { get; }
}
