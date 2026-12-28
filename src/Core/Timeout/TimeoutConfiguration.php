<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Timeout;

use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;

/**
 * The time limit a TimeoutExecutor applies by default, and the name its
 * TimeoutException gives the operation in the log.
 *
 * Preconditions: defaultSeconds is a finite number above 0, or the
 * constructor throws InvalidConfigurationException (1450); $message is the
 * application's own description of the operation (it is quoted, never
 * interpreted), not client input.
 *
 * Thread-safety: immutable; share it freely.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutConfiguration;
 * use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutExecutor;
 * use KaririCode\AsyncPrimitives\Exception\TimeoutException;
 *
 * $timeouts = new TimeoutExecutor(
 *     new TimeoutConfiguration(defaultSeconds: 0.01, message: 'invoice render'),
 * );
 *
 * try {
 *     $timeouts->execute(static fn () => usleep(20_000));
 * } catch (TimeoutException $refused) {
 *     assert($refused->operation === 'invoice render');
 * }
 *
 * assert(isset($refused));
 * ```
 *
 * References: ADR-002 (readonly vs final class + private(set)); ADR-009
 * (Timeouts).
 *
 * @see https://www.php.net/manual/en/function.pcntl-alarm.php
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class TimeoutConfiguration
{
    public function __construct(
        public float $defaultSeconds = 30.0,
        public string $message = '',
    ) {
        if (!is_finite($defaultSeconds) || $defaultSeconds <= 0.0) {
            throw InvalidConfigurationException::notPositive('defaultSeconds');
        }
    }
}
