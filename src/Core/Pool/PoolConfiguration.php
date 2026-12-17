<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Pool;

use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;

/**
 * How large a GenericPool may grow and how it treats idle resources: how
 * many to create up front, how long one may wait idle before it is closed
 * instead of lent, and whether each is checked before it is lent.
 *
 * Preconditions: 0 ≤ minSize ≤ maxSize, maxSize ≥ 1 and maxIdleTimeSec ≥ 0,
 * or the constructor throws InvalidConfigurationException (1450).
 * maxIdleTimeSec: 0 keeps idle resources however long they wait (as
 * HikariCP's idleTimeout 0 does); minSize only sizes the warm-up.
 *
 * Thread-safety: immutable; share it freely.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
 *
 *     // Close connections idle for 5 minutes, below a typical server-side idle timeout
 *     $config = new PoolConfiguration(minSize: 2, maxSize: 10, maxIdleTimeSec: 300, healthCheckOnAcquire: true);
 *
 * References: ADR-002 (readonly vs final class + private(set)); ADR-010
 * (Pool lending rules).
 *
 * @see https://github.com/brettwooldridge/HikariCP
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class PoolConfiguration
{
    public function __construct(
        public int $minSize = 2,
        public int $maxSize = 10,
        public int $maxIdleTimeSec = 300,
        public bool $healthCheckOnAcquire = true,
        public bool $warmupOnCreate = false,
    ) {
        match (true) {
            $minSize < 0 => throw InvalidConfigurationException::invalidValue('minSize', 'must be >= 0'),
            $maxSize < 1 => throw InvalidConfigurationException::invalidValue('maxSize', 'must be >= 1'),
            $minSize > $maxSize => throw InvalidConfigurationException::invalidValue('minSize', 'must not exceed maxSize'),
            $maxIdleTimeSec < 0 => throw InvalidConfigurationException::invalidValue('maxIdleTimeSec', 'must be >= 0 (0 means no limit)'),
            default => null,
        };
    }
}
