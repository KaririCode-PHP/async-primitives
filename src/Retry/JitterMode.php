<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Retry;

/**
 * Jitter distribution modes for backoff strategies.
 *
 * @since 4.0.0
 */
enum JitterMode
{
    /** delay = random(0, calculatedDelay) — most uniform spread. */
    case Full;

    /** delay = half + random(0, half) — bounded lower limit. */
    case Equal;

    /** delay = random(base, previousDelay × 3) — best herd mitigation. */
    case Decorrelated;
}
