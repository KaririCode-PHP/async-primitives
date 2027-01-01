<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Timeout;

use KaririCode\AsyncPrimitives\Exception\TimeoutException;

// ── Core: AlarmLimit ─────────────────────────────────────────────────
// The SIGALRM handler of one time limit, aware of the one around it.
// ─────────────────────────────────────────────────────────────────────

/**
 * A process has one alarm, and limits nest. Each limit therefore knows when the
 * alarm around it rings: the nearer of the two is armed, the limit that ran out
 * is the one that reports, and the outer alarm never moves back.
 *
 * Preconditions: created while no alarm is pending, with the handler and the
 * seconds of the alarm that was. An alarm the application set itself counts
 * like an outer limit when a function handles it; otherwise it only rings
 * after this limit, as the process would end or nothing would happen.
 *
 * Thread-safety: none; it belongs to one call of TimeoutExecutor::execute().
 *
 * Side effects: arms SIGALRM, and calls the handler around it when its time
 * has run out.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutExecutor;
 *
 * $executor = new TimeoutExecutor();
 * $sum = $executor->execute(static fn(): int => $executor->execute(static fn(): int => 1 + 1, 5.0), 2.0);
 *
 * assert($sum === 2); // an endless inner call would have ended after 2 s, not after 5 s
 * ```
 *
 * References: ADR-009; SPEC-001 §5.
 *
 * @see https://www.php.net/manual/en/function.pcntl-alarm.php
 *
 * @internal
 */
final class AlarmLimit
{
    /** alarm() takes an unsigned int; longer limits are held at about 68 years. */
    private const float MAX_ALARM_SECONDS = 2_147_483_647.0;

    private readonly float $endsAt;

    /** When the alarm around this limit rings; null when there is none, or it rang */
    private ?float $outerRingsAt;

    public function __construct(
        private readonly float $seconds,
        private readonly string $operation,
        private readonly mixed $outerHandler,
        int $outerSecondsLeft,
    ) {
        $now = self::now();
        $this->endsAt = $now + $seconds;
        // A limit around this one knows its time to the fraction; the seconds of alarm() are rounded
        $this->outerRingsAt = $outerSecondsLeft === 0 ? null : self::limitOf($outerHandler)?->ringsAt() ?? $now + (float) $outerSecondsLeft;
    }

    /** The handler of SIGALRM while this limit holds. */
    public function ring(int $signal, mixed $details = null): void
    {
        if (!$this->outerRingsFirst()) {
            throw TimeoutException::exceeded($this->seconds, $this->operation);
        }

        self::ringAt($this->endsAt); // the outer handler may return, and then this limit still holds
        $this->ringOuter($signal, $details);
    }

    /** Sets the alarm for this limit, or for the one around it when that runs out first. */
    public function arm(): void
    {
        if ($this->outerRingsFirst() && $this->outerIsDue()) {
            $this->ring(\SIGALRM);

            return;
        }

        self::ringAt($this->ringsAt());
    }

    /** Sets the alarm around this limit again, with the time it has left. */
    public function armOuter(): void
    {
        if ($this->outerRingsAt === null) {
            return;
        }

        // alarm() takes whole seconds: after many short calls it would never ring
        if ($this->outerIsDue() && \is_callable($this->outerHandler)) {
            $this->ringOuter(\SIGALRM, null);

            return;
        }

        self::ringAt($this->outerRingsAt);
    }

    private function ringOuter(int $signal, mixed $details): void
    {
        $this->outerRingsAt = null;

        if (\is_callable($this->outerHandler)) {
            ($this->outerHandler)($signal, $details);
        }
    }

    private function outerIsDue(): bool
    {
        return $this->outerRingsAt !== null && $this->outerRingsAt <= self::now();
    }

    /** The limit that the handler belongs to, or null when the application set it. */
    private static function limitOf(mixed $handler): ?self
    {
        $owner = $handler instanceof \Closure ? (new \ReflectionFunction($handler))->getClosureThis() : null;

        return $owner instanceof self ? $owner : null;
    }

    private function ringsAt(): float
    {
        return $this->outerRingsFirst() ? (float) $this->outerRingsAt : $this->endsAt;
    }

    private function outerRingsFirst(): bool
    {
        return $this->outerRingsAt !== null && $this->outerRingsAt < $this->endsAt && \is_callable($this->outerHandler);
    }

    /** Whole seconds, never early and at least one: alarm(0) would cancel. */
    private static function ringAt(float $time): void
    {
        pcntl_alarm((int) max(1.0, min(ceil($time - self::now()), self::MAX_ALARM_SECONDS)));
    }

    /** Seconds of the monotonic clock. */
    private static function now(): float
    {
        return (float) (int) hrtime(true) / 1e9;
    }
}
