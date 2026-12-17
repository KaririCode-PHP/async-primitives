<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Clock;

use Psr\Clock\ClockInterface;

/**
 * The wall clock behind PSR-20, for code that needs "now": timestamps,
 * windows and idle times measured against real time.
 *
 * Inject ClockInterface rather than calling time functions, so tests can
 * substitute a clock they control (Spec V4.3.3 §19.2). Intervals and
 * timeouts measured inside one process use hrtime(), which is monotonic.
 *
 * Preconditions: the time zone is the one given, or PHP's default when
 * null; wall time can step (an NTP correction), so it is not for measuring
 * short durations.
 *
 * Thread-safety: stateless.
 *
 * Side effects: reads the system time.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Core\Clock\SystemClock;
 *     use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsCollector;
 *
 *     // Production reads the system clock; tests pass a PSR-20 clock they control
 *     $metrics = new InMemoryMetricsCollector(new SystemClock(new \DateTimeZone('UTC')));
 *
 * References: ADR-006 (Time and Randomness); PHP-FIG PSR-20.
 *
 * @see https://www.php-fig.org/psr/psr-20/
 *
 * @since 4.1.0
 *
 * @api
 */
final readonly class SystemClock implements ClockInterface
{
    public function __construct(
        private ?\DateTimeZone $timezone = null,
    ) {}

    #[\Override]
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', $this->timezone);
    }
}
