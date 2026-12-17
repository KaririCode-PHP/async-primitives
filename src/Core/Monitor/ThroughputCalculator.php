<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Monitor;

use KaririCode\AsyncPrimitives\Core\Clock\SystemClock;
use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;
use Psr\Clock\ClockInterface;

/**
 * Operations per second over a sliding window (60 s by default): record()
 * stamps each completed operation, and the stamps that leave the window are
 * dropped from the front of a queue, so recording stays O(1) amortised at
 * any rate.
 *
 * Preconditions: windowSeconds is a finite number above 0, or the
 * constructor throws InvalidConfigurationException (1450). Time comes from
 * the injected PSR-20 clock; stamps are kept in the order recorded, so a
 * clock that steps back delays the expiry of what was recorded before the
 * step. During the first window the rate is averaged over the whole window,
 * which reads low.
 *
 * Thread-safety: mutable state of one process.
 *
 * Side effects: record() and reset() change the window; the reads drop
 * stamps that left it.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Core\Monitor\ThroughputCalculator;
 *
 *     $throughput = new ThroughputCalculator(windowSeconds: 60.0);
 *     $throughput->record(); // once per processed item
 *     printf("%.1f ops/s over the last minute\n", $throughput->opsPerSecond());
 *
 * References: ADR-006 (Time and Randomness).
 *
 * @see https://www.php-fig.org/psr/psr-20/
 *
 * @since 4.0.0
 *
 * @api
 */
final class ThroughputCalculator
{
    /** @var \SplQueue<float> Completion stamps (Unix seconds), oldest first */
    private \SplQueue $stamps;

    public function __construct(
        private readonly float $windowSeconds = 60.0,
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
        if (!is_finite($windowSeconds) || $windowSeconds <= 0.0) {
            throw InvalidConfigurationException::invalidValue('windowSeconds', 'must be a finite number above 0');
        }

        $this->stamps = new \SplQueue();
    }

    public function record(): void
    {
        $now = $this->seconds();
        $this->stamps->enqueue($now);
        $this->prune($now);
    }

    /**
     * Operations per second within the current window.
     */
    public function opsPerSecond(): float
    {
        return (float) $this->totalInWindow() / $this->windowSeconds;
    }

    public function totalInWindow(): int
    {
        $this->prune($this->seconds());

        return $this->stamps->count();
    }

    public function reset(): void
    {
        $this->stamps = new \SplQueue();
    }

    private function prune(float $now): void
    {
        $cutoff = $now - $this->windowSeconds;

        while (!$this->stamps->isEmpty() && $this->stamps->bottom() < $cutoff) {
            $this->stamps->dequeue();
        }
    }

    private function seconds(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }
}
