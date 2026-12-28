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
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
 *
 * // close connections idle for 4 minutes, below the 5 the server would allow
 * $config = new PoolConfiguration(maxSize: 20, maxIdleTimeSec: 240);
 *
 * assert($config->minSize === 2 && $config->maxSize === 20);
 * assert($config->healthCheckOnAcquire && !$config->warmupOnCreate);
 * ```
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
            $minSize < 0 => throw InvalidConfigurationException::belowMinimum('minSize', 0),
            $maxSize < 1 => throw InvalidConfigurationException::belowMinimum('maxSize', 1),
            $minSize > $maxSize => throw InvalidConfigurationException::aboveOther('minSize', 'maxSize'),
            $maxIdleTimeSec < 0 => throw InvalidConfigurationException::belowMinimum('maxIdleTimeSec', 0),
            default => null,
        };
    }
}
