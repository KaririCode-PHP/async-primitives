<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * Thrown when all retry attempts are exhausted.
 *
 * Carries the last encountered throwable as the previous exception
 * and records the total number of attempts made.
 *
 * @since 4.0.0
 */
final class RetryFailedException extends AsyncPrimitivesException implements Runtime
{
    private function __construct(
        string $message,
        public readonly int $attempts,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 1000, $previous);
    }

    public static function allAttemptsFailed(
        int $attempts,
        ?\Throwable $previous = null,
    ): self {
        return new self(
            "Operation failed after {$attempts} attempt(s)",
            $attempts,
            $previous,
        );
    }

    public static function allFallbacksFailed(int $operations, ?\Throwable $previous = null): self
    {
        return new self("All fallback operations failed ({$operations} tried)", $operations, $previous);
    }
}
