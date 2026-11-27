<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Timeout;

use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;

/**
 * Immutable timeout configuration.
 *
 * References: ADR-002 (readonly vs final class + private(set)).
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Timeout\TimeoutConfiguration;
 *     use KaririCode\AsyncPrimitives\Timeout\TimeoutExecutor;
 *
 *     $timeouts = new TimeoutExecutor(new TimeoutConfiguration(defaultSeconds: 5.0));
 *
 * @since 4.0.0
 */
final readonly class TimeoutConfiguration
{
    public function __construct(
        public float $defaultSeconds = 30.0,
        public string $message = '',
    ) {
        if ($defaultSeconds <= 0.0) {
            throw InvalidConfigurationException::invalidValue('defaultSeconds', 'must be > 0');
        }
    }
}
