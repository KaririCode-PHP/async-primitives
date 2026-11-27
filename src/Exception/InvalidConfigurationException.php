<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * A configuration object was given a value outside its allowed range.
 *
 * Family: Configuration (Spec V4.3.3 §8.4); raised by the constructors of
 * PoolConfiguration, RetryConfiguration and TimeoutConfiguration, so an
 * illegal configuration cannot exist (§6).
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Pool\PoolConfiguration;
 *
 *     new PoolConfiguration(minSize: 5, maxSize: 2); // InvalidConfigurationException (1450)
 *
 * @since 4.1.0
 */
final class InvalidConfigurationException extends AsyncPrimitivesException implements Configuration
{
    public static function invalidValue(string $field, string $rule): self
    {
        return new self("Invalid configuration: {$field} {$rule}.", 1450);
    }
}
