<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * Thrown when an operation exceeds its configured time limit.
 *
 * @since 4.0.0
 */
final class TimeoutException extends AsyncPrimitivesException implements Runtime
{
    /**
     * @param bool $operationCompleted true when the operation finished late (its effects
     *                                 happened); false when it was interrupted
     */
    private function __construct(
        string $message,
        public readonly float $limitSeconds,
        public readonly bool $operationCompleted = false,
    ) {
        parent::__construct($message, 1200);
    }

    public static function exceeded(float $limitSeconds, string $context = ''): self
    {
        $message = $context !== ''
            ? $context
            : "Operation timed out after {$limitSeconds}s";

        return new self($message, $limitSeconds);
    }

    /**
     * The operation finished, but after the limit: it could not be interrupted
     * (no ext-pcntl, inside a Fiber, or below the one-second alarm resolution).
     */
    public static function completedLate(float $limitSeconds, float $elapsedSeconds, string $context = ''): self
    {
        $detail = sprintf('finished after %.3fs, over the %ss limit; it was not interrupted', $elapsedSeconds, $limitSeconds);

        return new self($context !== '' ? "{$context} ({$detail})" : "Operation {$detail}", $limitSeconds, true);
    }
}
