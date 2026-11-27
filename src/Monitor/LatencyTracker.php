<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Monitor;

/**
 * Approximate percentile tracker using a fixed-size reservoir.
 *
 * Maintains the last N observations in a circular buffer and
 * computes P50/P95/P99 on demand via partial sort.
 *
 * Memory: O(N) where N = reservoir size (default 1 024).
 * Percentile query: O(N log N) due to sort; acceptable for
 * reservoir sizes ≤10 000.
 *
 * Preconditions: durations are in milliseconds; percentiles cover the last
 * reservoirSize observations (a ring buffer, 1 024 by default), while
 * count() counts every observation ever recorded.
 *
 * Thread-safety: mutable: one tracker per operation, within one process.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Monitor\LatencyTracker;
 *
 *     $tracker = new LatencyTracker(reservoirSize: 1_000);
 *     $tracker->record(18.2);
 *     printf("p50 %.1f ms, p99 %.1f ms over %d calls\n", $tracker->p50(), $tracker->p99(), count($tracker));
 *
 * @since 4.0.0
 */
final class LatencyTracker implements \Countable
{
    /** @var array<int, float> Circular buffer */
    private array $observations = [];

    private int $cursor = 0;
    /** @var int<0, max> */
    private int $totalCount = 0;

    public function __construct(
        private readonly int $reservoirSize = 1_024,
    ) {}

    public function record(float $durationMs): void
    {
        if (\count($this->observations) < $this->reservoirSize) {
            $this->observations[] = $durationMs;
        } else {
            $this->observations[$this->cursor % $this->reservoirSize] = $durationMs;
        }

        ++$this->cursor;
        ++$this->totalCount;
    }

    public function percentile(float $p): float
    {
        if ($this->observations === []) {
            return 0.0;
        }

        $sorted = $this->observations;
        sort($sorted);

        $index = (int) ceil(($p / 100.0) * \count($sorted)) - 1;
        $index = max(0, min($index, \count($sorted) - 1));

        return $sorted[$index];
    }

    public function p50(): float
    {
        return $this->percentile(50.0);
    }

    public function p95(): float
    {
        return $this->percentile(95.0);
    }

    public function p99(): float
    {
        return $this->percentile(99.0);
    }

    #[\Override]
    public function count(): int
    {
        return $this->totalCount;
    }

    public function average(): float
    {
        if ($this->observations === []) {
            return 0.0;
        }

        return array_sum($this->observations) / \count($this->observations);
    }

    public function reset(): void
    {
        $this->observations = [];
        $this->cursor = 0;
        $this->totalCount = 0;
    }
}
