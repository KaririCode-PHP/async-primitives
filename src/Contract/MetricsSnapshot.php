<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Contract;

/**
 * Point-in-time snapshot of collected metrics.
 *
 * Example:
 *
 *     $snapshot = $metrics->snapshot();
 *     foreach ($snapshot->counters as $metric => $count) {
 *         printf("%s=%d at %s\n", $metric, $count, $snapshot->capturedAt->format(DATE_ATOM));
 *     }
 *
 * @since 4.0.0
 */
interface MetricsSnapshot
{
    /** @var array<string, float> Keyed by operation name */
    public array $latencies { get; }

    /** @var array<string, int> All counter values keyed by metric name */
    public array $counters { get; }

    /** @var array<string, int|float> All gauge values keyed by metric name */
    public array $gauges { get; }

    public \DateTimeImmutable $capturedAt { get; }
}
