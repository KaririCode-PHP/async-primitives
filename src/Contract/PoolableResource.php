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
 * ```php
 * use KaririCode\AsyncPrimitives\Contract\PoolableResource;
 * use KaririCode\AsyncPrimitives\Core\Pool\GenericPool;
 *
 * $cart = new class implements PoolableResource {
 *     public string $id = 'buffer-1';
 *     public array $items = [];
 *     public function isHealthy(): bool
 *     {
 *         return true;
 *     }
 *     public function reset(): void
 *     {
 *         $this->items = [];   // nothing of the last borrower survives
 *     }
 *     public function close(): void {}
 * };
 * $pool = new GenericPool(static fn (): PoolableResource => $cart);
 *
 * $borrowed = $pool->acquire();
 * $borrowed->items[] = 'sku-A1';
 * $pool->release($borrowed);
 *
 * assert($pool->acquire()->items === []);
 * ```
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
