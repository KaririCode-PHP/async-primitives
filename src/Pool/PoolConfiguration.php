<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Pool;

use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;

/**
 * Immutable pool sizing and lifecycle configuration.
 *
 * References: ADR-002 (readonly vs final class + private(set)).
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Pool\PoolConfiguration;
 *
 *     $config = new PoolConfiguration(minSize: 2, maxSize: 10, maxIdleTimeSec: 300, healthCheckOnAcquire: true);
 *
 * @since 4.0.0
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
            $maxIdleTimeSec < 0 => throw InvalidConfigurationException::invalidValue('maxIdleTimeSec', 'must be >= 0'),
            default => null,
        };
    }
}
