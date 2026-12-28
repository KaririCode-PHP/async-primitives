<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Contract\Exception\DeadlineExceeded;
use KaririCode\Exception\RuntimeException;

/**
 * An operation went past its time limit: either it was interrupted
 * (exceeded(), $operationCompleted false), or it could not be interrupted
 * and finished late (completedLate(), $operationCompleted true, so its
 * effects happened). False does not prove that nothing happened: a long call
 * inside an extension ends its work before the interruption arrives. The
 * context names the operation for the log, as the
 * typed `$operation`; the message states the rule and the limit only
 * (Specification 4.8.1 §8.4; ADR-013).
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
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutExecutor;
 * use KaririCode\AsyncPrimitives\Exception\TimeoutException;
 *
 * $sent = false;
 *
 * try {
 *     new TimeoutExecutor()->execute(static function () use (&$sent): void {
 *         usleep(20_000);
 *         $sent = true;
 *     }, overrideSeconds: 0.01);
 * } catch (TimeoutException $refused) {
 *     // finished late: the e-mail did go out, so do not send it again
 *     assert($refused->operationCompleted && $sent);
 * }
 *
 * assert(isset($refused));
 * ```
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
    /** The name the caller gave the operation, or '' when it gave none. */
    public private(set) string $operation = '';

    /** How long the operation ran, when it completed late. */
    public private(set) ?float $elapsedSeconds = null;

    private function __construct(AsyncCode $code, string $message, public readonly float $limitSeconds, public readonly bool $operationCompleted)
    {
        parent::__construct($code, $message);
    }

    public static function exceeded(float $limitSeconds, string $context = ''): self
    {
        $exceeded = new self(code: AsyncCode::TimeoutExceeded, message: sprintf('The operation did not finish within %ss and was interrupted.', self::seconds($limitSeconds)), limitSeconds: $limitSeconds, operationCompleted: false);
        $exceeded->operation = $context;

        return $exceeded;
    }

    public static function completedLate(float $limitSeconds, float $elapsedSeconds, string $context = ''): self
    {
        $late = new self(code: AsyncCode::CompletedLate, message: sprintf('The operation finished over the %ss limit; it was not interrupted.', self::seconds($limitSeconds)), limitSeconds: $limitSeconds, operationCompleted: true);
        $late->operation = $context;
        $late->elapsedSeconds = $elapsedSeconds;

        return $late;
    }

    private static function seconds(float $seconds): string
    {
        return rtrim(rtrim(sprintf('%.3F', $seconds), '0'), '.');
    }
}
