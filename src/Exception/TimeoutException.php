<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Contract\Exception\DeadlineExceeded;
use KaririCode\Exception\RuntimeException;

/**
 * An operation went past its time limit: either it was interrupted
 * (exceeded(), $operationCompleted false), or it could not be interrupted
 * and finished late (completedLate(), $operationCompleted true, so its
 * effects happened). The context names the operation for the log.
 *
 * ARFA 1.3: P5 (a deadline as a typed failure). Spec V4.3.3: final, a
 * kariricode/contract DeadlineExceeded failure, the subfamily of Runtime
 * for a time limit (ADR-012), built by named constructors. It keeps the
 * Runtime base, so a catch of Runtime or of that base still catches it.
 *
 * Preconditions: the context is the application's description of the
 * operation, never client input.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $report = $timeouts->execute(static fn (): Report => $builder->build(), 2.0);
 *     } catch (TimeoutException $e) {
 *         $e->operationCompleted;   // true: the report was built, too late
 *     }
 *
 * References: KaririCode Spec V4.3.3 §8.4; ADR-007; ADR-009 (Timeouts);
 * ADR-012; KaririCode Specification ADR-001.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class TimeoutException extends RuntimeException implements DeadlineExceeded
{
    private function __construct(AsyncCode $code, string $message, public readonly float $limitSeconds, public readonly bool $operationCompleted)
    {
        parent::__construct($code, $message);
    }

    public static function exceeded(float $limitSeconds, string $context = ''): self
    {
        return new self(code: AsyncCode::TimeoutExceeded, message: sprintf('%s did not finish within %ss and was interrupted.', self::subject($context), self::seconds($limitSeconds)), limitSeconds: $limitSeconds, operationCompleted: false);
    }

    public static function completedLate(float $limitSeconds, float $elapsedSeconds, string $context = ''): self
    {
        return new self(code: AsyncCode::CompletedLate, message: sprintf('%s finished after %.3fs, over the %ss limit; it was not interrupted.', self::subject($context), $elapsedSeconds, self::seconds($limitSeconds)), limitSeconds: $limitSeconds, operationCompleted: true);
    }

    private static function subject(string $context): string
    {
        return $context === '' ? 'The operation' : 'The operation ' . self::quote($context);
    }

    private static function seconds(float $seconds): string
    {
        return rtrim(rtrim(sprintf('%.3F', $seconds), '0'), '.');
    }
}
