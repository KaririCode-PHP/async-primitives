<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Exception\ConfigurationException;
use KaririCode\Exception\ErrorCode;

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
 * Preconditions: each named constructor states one rule in a fixed text; the
 * parameter is `$field`, and the bounds of the rule are `$minimum`,
 * `$maximum` and `$other` (Specification 4.8.1 §8.4; ADR-013). invalidValue(),
 * which takes the rule's text from its caller, stays deprecated until 6.0.0.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
 * use KaririCode\AsyncPrimitives\Exception\AsyncCode;
 * use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
 *
 * try {
 *     new PoolConfiguration(minSize: 5, maxSize: 2);
 * } catch (InvalidConfigurationException $refused) {
 *     assert($refused->errorCode === AsyncCode::InvalidConfiguration);
 *     assert($refused->field === 'minSize' && $refused->other === 'maxSize');
 * }
 *
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Spec V4.3.3 §6, §8.4; ADR-007; ADR-004 (backoff
 * bounds); ADR-009 (time limits); ADR-014 (the deprecated constructor).
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidConfigurationException extends ConfigurationException
{
    /** The configuration parameter that breaks its rule. */
    public private(set) string $field = '';

    /** The least value the parameter accepts, when its rule is a floor or a range. */
    public private(set) int|float|null $minimum = null;

    /** The greatest value the parameter accepts, when its rule is a range. */
    public private(set) int|float|null $maximum = null;

    /** The parameter whose value bounds this one. */
    public private(set) ?string $other = null;

    /**
     * @deprecated 5.1.1 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-014).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function belowMinimum(string $field, int $minimum): self
    {
        $invalid = new self(errorCode: AsyncCode::InvalidConfiguration, message: sprintf('The configuration value %s must be >= %d.', self::quote($field), $minimum));
        $invalid->field = $field;
        $invalid->minimum = $minimum;

        return $invalid;
    }

    public static function notPositive(string $field): self
    {
        $invalid = new self(errorCode: AsyncCode::InvalidConfiguration, message: sprintf('The configuration value %s must be a finite number above 0.', self::quote($field)));
        $invalid->field = $field;

        return $invalid;
    }

    public static function notFiniteOrBelow(string $field, float $minimum): self
    {
        $invalid = new self(errorCode: AsyncCode::InvalidConfiguration, message: sprintf('The configuration value %s must be a finite number >= %s.', self::quote($field), self::number($minimum)));
        $invalid->field = $field;
        $invalid->minimum = $minimum;

        return $invalid;
    }

    public static function outsideRange(string $field, float $minimum, float $maximum): self
    {
        $invalid = new self(
            errorCode: AsyncCode::InvalidConfiguration,
            message: sprintf('The configuration value %s must be between %s and %s.', self::quote($field), self::number($minimum), self::number($maximum)),
        );
        $invalid->field = $field;
        $invalid->minimum = $minimum;
        $invalid->maximum = $maximum;

        return $invalid;
    }

    public static function belowOther(string $field, string $other): self
    {
        $invalid = new self(errorCode: AsyncCode::InvalidConfiguration, message: sprintf('The configuration value %s must be >= %s.', self::quote($field), self::quote($other)));
        $invalid->field = $field;
        $invalid->other = $other;

        return $invalid;
    }

    public static function aboveOther(string $field, string $other): self
    {
        $invalid = new self(errorCode: AsyncCode::InvalidConfiguration, message: sprintf('The configuration value %s must not exceed %s.', self::quote($field), self::quote($other)));
        $invalid->field = $field;
        $invalid->other = $other;

        return $invalid;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the rule, which states it (Specification 4.8.1 §8.4; ADR-013).
     */
    public static function invalidValue(string $field, string $rule): self
    {
        $invalid = new self(errorCode: AsyncCode::InvalidConfiguration, message: sprintf('The configuration value %s %s.', self::quote($field), $rule));
        $invalid->field = $field;

        return $invalid;
    }

    /** A bound as the rule writes it: 1, 0.5. */
    private static function number(float $value): string
    {
        return rtrim(rtrim(sprintf('%.3F', $value), '0'), '.');
    }
}
