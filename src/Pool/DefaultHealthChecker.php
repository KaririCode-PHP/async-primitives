<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Pool;

use KaririCode\AsyncPrimitives\Contract\HealthChecker;
use KaririCode\AsyncPrimitives\Contract\PoolableResource;

/**
 * Default health checker that delegates to the resource itself.
 *
 * Catches any exception thrown by the resource during the health
 * check and treats it as unhealthy.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Pool\DefaultHealthChecker;
 *     use KaririCode\AsyncPrimitives\Pool\GenericPool;
 *
 *     // Asks the resource itself (isHealthy()); a check that throws counts as unhealthy
 *     $pool = new GenericPool(static fn (): DatabaseConnection => DatabaseConnection::open($dsn), healthChecker: new DefaultHealthChecker());
 *
 * @since 4.0.0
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
