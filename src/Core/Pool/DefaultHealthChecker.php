<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Pool;

use KaririCode\AsyncPrimitives\Contract\HealthChecker;
use KaririCode\AsyncPrimitives\Contract\PoolableResource;

/**
 * Asks the resource itself (isHealthy()), and counts a check that throws as
 * unhealthy, so a broken resource is closed instead of breaking acquire().
 *
 * Preconditions: none beyond PoolableResource's: isHealthy() is cheap.
 *
 * Thread-safety: stateless; one instance serves every pool.
 *
 * Side effects: whatever the resource's isHealthy() does (a ping, a cheap
 * query).
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Core\Pool\DefaultHealthChecker;
 *     use KaririCode\AsyncPrimitives\Core\Pool\GenericPool;
 *
 *     $pool = new GenericPool(static fn (): DatabaseConnection => DatabaseConnection::open($dsn), healthChecker: new DefaultHealthChecker());
 *
 * References: ADR-010 (Pool lending rules).
 *
 * @see https://commons.apache.org/proper/commons-pool/
 *
 * @since 4.0.0
 *
 * @api
 */
final class DefaultHealthChecker implements HealthChecker
{
    #[\Override]
    public function check(PoolableResource $resource): bool
    {
        try {
            return $resource->isHealthy();
        } catch (\Throwable) {
            return false;
        }
    }
}
