<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * Every attempt of a retried operation failed, or every operation of a
 * fallback chain did. The last failure is the previous exception, and
 * $attempts counts the calls made (for a fallback chain, the operations
 * tried).
 *
 * ARFA 1.3: P5 (a failure that names how much was tried). Spec V4.3.3:
 * final, a kariricode/contract Runtime failure, built by named
 * constructors.
 *
 * Preconditions: none.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
 * use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;
 * use KaririCode\AsyncPrimitives\Exception\RetryFailedException;
 *
 * $retry = new RetryExecutor(new FixedBackoff(5));
 *
 * try {
 *     $retry->execute(static fn () => throw new \RuntimeException('gateway busy'), maxAttempts: 3);
 * } catch (RetryFailedException $refused) {
 *     assert($refused->attempts === 3);
 *     assert($refused->getPrevious()?->getMessage() === 'gateway busy');
 * }
 *
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Spec V4.3.3 §8.4; ADR-004, ADR-007; ADR-013 (two
 * codes until 6.0.0).
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class RetryFailedException extends RuntimeException
{
    private function __construct(AsyncCode $code, string $message, public readonly int $attempts, ?\Throwable $previous)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function allAttemptsFailed(int $attempts, ?\Throwable $previous = null): self
    {
        return new self(code: AsyncCode::RetryFailed, message: sprintf('The operation failed after %d attempt(s).', $attempts), attempts: $attempts, previous: $previous);
    }

    public static function allFallbacksFailed(int $operations, ?\Throwable $previous = null): self
    {
        return new self(code: AsyncCode::FallbacksFailed, message: sprintf('All %d operation(s) of the fallback chain failed.', $operations), attempts: $operations, previous: $previous);
    }
}
