<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A configuration value breaks its rule: a pool whose minimum exceeds its
 * maximum or whose maximum is 0, a retry budget below one call, a timeout
 * that is not positive. The configuration objects refuse such values when
 * they are built (Spec V4.3.3 §6: illegal states are unrepresentable).
 *
 * ARFA 1.3: P5 (fail at bootstrap). Spec V4.3.3: final, a
 * kariricode/contract Configuration failure, built by a named
 * constructor.
 *
 * Preconditions: $field names the parameter; $rule is the library's fixed
 * text for the rule.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new PoolConfiguration(minSize: 5, maxSize: 2);   // InvalidConfigurationException 1450
 *
 * References: KaririCode Spec V4.3.3 §6, §8.4; ADR-007; ADR-004 (backoff
 * bounds); ADR-009 (time limits).
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidConfigurationException extends ConfigurationException
{
    public static function invalidValue(string $field, string $rule): self
    {
        return new self(AsyncCode::InvalidConfiguration, sprintf('The configuration value %s %s.', self::quote($field), $rule));
    }
}
