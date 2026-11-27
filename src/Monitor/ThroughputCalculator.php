<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Monitor;

use KaririCode\AsyncPrimitives\Clock\SystemClock;
use Psr\Clock\ClockInterface;

/**
 * Sliding-window throughput calculator.
 *
 * Records timestamps of completed operations and derives ops/sec
 * over a configurable window (default 60 s).
 *
 * Preconditions: the window is in seconds and time comes from the injected
 * PSR-20 clock; record() keeps one timestamp per event until it leaves the
 * window, so memory grows with rate × window.
 *
 * Thread-safety: mutable state of one process.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Monitor\ThroughputCalculator;
 *
 *     $throughput = new ThroughputCalculator(windowSeconds: 60.0);
 *     $throughput->record(); // once per processed item
 *     printf("%.1f ops/s over the last minute\n", $throughput->opsPerSecond());
 *
 * @since 4.0.0
 */
final class ThroughputCalculator
{
    /** @var list<float> Completion timestamps (microtime) */
    private array $timestamps = [];

    public function __construct(
        private readonly float $windowSeconds = 60.0,
        private readonly ClockInterface $clock = new SystemClock(),
    ) {}

    public function record(): void
    {
        $now = $this->seconds();
        $this->timestamps[] = $now;
        $this->prune($now);
    }

    /**
     * Operations per second within the current window.
     */
    public function opsPerSecond(): float
    {
        $now = $this->seconds();
        $this->prune($now);

        if ($this->timestamps === []) {
            return 0.0;
        }

        return \count($this->timestamps) / $this->windowSeconds;
    }

    public function totalInWindow(): int
    {
        $this->prune($this->seconds());

        return \count($this->timestamps);
    }

    public function reset(): void
    {
        $this->timestamps = [];
    }

    private function prune(float $now): void
    {
        $cutoff = $now - $this->windowSeconds;

        $this->timestamps = array_values(
            array_filter(
                $this->timestamps,
                static fn(float $ts): bool => $ts >= $cutoff,
            ),
        );
    }

    private function seconds(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }
}
