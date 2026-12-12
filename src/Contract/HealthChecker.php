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
 *     use KaririCode\AsyncPrimitives\Contract\HealthChecker;
 *     use KaririCode\AsyncPrimitives\Contract\PoolableResource;
 *
 *     final class PingHealthChecker implements HealthChecker
 *     {
 *         public function check(PoolableResource $resource): bool
 *         {
 *             return $resource->isHealthy(); // or a cheap query against it
 *         }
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
interface HealthChecker
{
    /**
     * Verify whether the resource is healthy and reusable.
     */
    public function check(PoolableResource $resource): bool;
}
