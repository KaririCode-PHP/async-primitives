<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Monitor;

use KaririCode\AsyncPrimitives\Exception\InvalidConfigurationException;

/**
 * Latency percentiles over the most recent observations: a ring buffer
 * keeps the last N durations (a sliding window, not a random sample) and
 * percentile() reads them by the nearest-rank method.
 *
 * Memory is O(N); a percentile sorts the window, O(N log N), which is cheap
 * for the default 1 024 and acceptable up to about 10 000.
 *
 * Preconditions: durations are in milliseconds; reservoirSize ≥ 1, or the
 * constructor throws InvalidConfigurationException (1450). Percentiles and
 * average() cover the window only, while count() counts every observation
 * since the last reset(); $p outside 0–100 reads the smallest or largest
 * value.
 *
 * Thread-safety: mutable: one tracker per operation, within one process.
 *
 * Side effects: record() and reset() change the window.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Monitor\LatencyTracker;
 *
 * $tracker = new LatencyTracker(reservoirSize: 3);
 * foreach ([900.0, 10.0, 20.0, 30.0] as $duration) {
 *     $tracker->record($duration);
 * }
 *
 * // the 900 ms call left the window; count() still includes it
 * assert($tracker->p99() === 30.0);
 * assert($tracker->p50() === 20.0 && $tracker->average() === 20.0);
 * assert(count($tracker) === 4);
 * ```
 *
 * References: the nearest-rank definition of a percentile.
 *
 * @see https://en.wikipedia.org/wiki/Percentile#The_nearest-rank_method
 *
 * @since 4.0.0
 *
 * @api
 */
final class LatencyTracker implements \Countable
{
    /** @var array<int, float> Ring buffer of the last reservoirSize durations */
    private array $observations = [];

    private int $cursor = 0;

    /** @var int<0, max> */
    private int $totalCount = 0;

    public function __construct(
        private readonly int $reservoirSize = 1_024,
    ) {
        if ($reservoirSize < 1) {
            throw InvalidConfigurationException::belowMinimum('reservoirSize', 1);
        }
    }

    public function record(float $durationMs): void
    {
        $this->observations[$this->cursor] = $durationMs;
        $this->cursor = ($this->cursor + 1) % $this->reservoirSize;
        ++$this->totalCount;
    }

    public function percentile(float $p): float
    {
        if ($this->observations === []) {
            return 0.0;
        }

        $sorted = $this->observations;
        sort($sorted); // reindexes from 0

        $rank = (int) ceil($p / 100.0 * (float) \count($sorted));

        return $sorted[max(1, min($rank, \count($sorted))) - 1];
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

        return array_sum($this->observations) / (float) \count($this->observations);
    }

    public function reset(): void
    {
        $this->observations = [];
        $this->cursor = 0;
        $this->totalCount = 0;
    }
}
