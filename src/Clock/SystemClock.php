<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Clock;

use Psr\Clock\ClockInterface;

/**
 * The wall clock behind PSR-20, for code that needs "now": timestamps,
 * delays and leases measured against real time.
 *
 * Inject ClockInterface rather than calling time functions, so tests can
 * substitute a clock they control (Spec V4.3.3 §19.2). Intervals and
 * timeouts measured inside one process use hrtime(), which is monotonic.
 *
 * Thread-safety: stateless.
 *
 * Side effects: reads the system time.
 *
 * References: ADR-006 (Time and Randomness).
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Clock\SystemClock;
 *     use KaririCode\AsyncPrimitives\Monitor\InMemoryMetricsCollector;
 *
 *     // Production reads the system clock; tests pass a PSR-20 clock they control
 *     $metrics = new InMemoryMetricsCollector(new SystemClock(new \DateTimeZone('UTC')));
 *
 * @since 4.1.0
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
