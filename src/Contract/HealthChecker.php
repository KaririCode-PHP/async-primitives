<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * Decides whether an idle pooled resource may be lent again, with knowledge
 * of the resource type (TCP ping, Redis PING, SQL SELECT 1).
 *
 * Preconditions: return false rather than throw (DefaultHealthChecker turns
 * a throwing isHealthy() into false), and keep check() cheap: it can run on
 * every acquire() (PoolConfiguration::$healthCheckOnAcquire).
 *
 * Thread-safety: a check that keeps no state can serve several pools.
 *
 * Side effects: may probe the resource (a ping, a cheap query); it never
 * resets, releases or closes it — the pool acts on the answer.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Contract\HealthChecker;
 * use KaririCode\AsyncPrimitives\Contract\PoolableResource;
 * use KaririCode\AsyncPrimitives\Core\Pool\GenericPool;
 *
 * // lends a session again only while its token has not been revoked
 * $revocationCheck = new class implements HealthChecker {
 *     public array $revoked = [];
 *
 *     public function check(PoolableResource $resource): bool
 *     {
 *         return !in_array($resource->id, $this->revoked, true);
 *     }
 * };
 *
 * $next = 0;
 * $pool = new GenericPool(static function () use (&$next): PoolableResource {
 *     return new class ('session-' . ++$next) implements PoolableResource {
 *         public function __construct(public readonly string $id) {}
 *         public function isHealthy(): bool
 *         {
 *             return true;
 *         }
 *         public function reset(): void {}
 *         public function close(): void {}
 *     };
 * }, healthChecker: $revocationCheck);
 *
 * $pool->release($pool->acquire());
 * $revocationCheck->revoked = ['session-1'];
 *
 * assert($pool->acquire()->id === 'session-2');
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
interface HealthChecker
{
    /**
     * Verify whether the resource is healthy and reusable.
     */
    public function check(PoolableResource $resource): bool;
}
