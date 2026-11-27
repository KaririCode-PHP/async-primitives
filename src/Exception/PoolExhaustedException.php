<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * Thrown when the pool cannot provide a resource because it has
 * reached maximum capacity and no idle resources are available.
 *
 * @since 4.0.0
 */
final class PoolExhaustedException extends AsyncPrimitivesException implements Runtime
{
    private function __construct(
        string $message,
        public readonly int $maxSize,
        public readonly int $activeCount,
    ) {
        parent::__construct($message, 1100);
    }

    public static function exhausted(int $maxSize, int $activeCount): self
    {
        return new self(
            "Pool exhausted: {$activeCount}/{$maxSize} resources in use",
            $maxSize,
            $activeCount,
        );
    }
}
