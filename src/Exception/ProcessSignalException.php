<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Exception\ConfigurationException;
use KaririCode\Exception\ErrorCode;

/**
 * A signal handler could not be installed: ext-pcntl is not loaded, or the
 * system refused the signal (SIGKILL and SIGSTOP cannot be caught, and a
 * number outside the platform's range is no signal). Each reason has its
 * named constructor and a fixed text; the signal is the typed `$signal`
 * (Specification 4.8.1 §8.4; ADR-013). registrationFailed(), which takes the
 * reason's text from its caller, stays deprecated until 6.0.0.
 *
 * ARFA 1.3: P5 (an environment problem reported at setup). Spec V4.3.3:
 * final, a kariricode/contract Configuration failure, built by a named
 * constructor.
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
 * use KaririCode\AsyncPrimitives\Core\Process\SignalHandler;
 * use KaririCode\AsyncPrimitives\Exception\ProcessSignalException;
 *
 * try {
 *     new SignalHandler()->on(SIGKILL, static fn () => null);
 * } catch (ProcessSignalException $refused) {
 *     assert($refused->signal === SIGKILL);
 * }
 *
 * assert(isset($refused));
 * ```
 *
 * References: PHP manual, pcntl_signal(); KaririCode Spec V4.3.3 §8.4;
 * ADR-007; ADR-014 (the deprecated constructor).
 *
 * @see https://www.php.net/manual/en/function.pcntl-signal.php
 *
 * @api
 */
final class ProcessSignalException extends ConfigurationException
{
    /** The number of the signal whose handler could not be installed; 0 when the deprecated constructor built the exception. */
    public private(set) int $signal = 0;

    /**
     * @deprecated 5.1.1 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-014).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function pcntlUnavailable(int $signal): self
    {
        $failure = new self(errorCode: AsyncCode::SignalRegistrationFailed, message: sprintf('The handler for signal %d could not be installed: ext-pcntl is not available.', $signal));
        $failure->signal = $signal;

        return $failure;
    }

    public static function uncatchable(int $signal): self
    {
        $failure = new self(errorCode: AsyncCode::SignalRegistrationFailed, message: sprintf('The handler for signal %d could not be installed: SIGKILL and SIGSTOP cannot be caught.', $signal));
        $failure->signal = $signal;

        return $failure;
    }

    public static function notASignal(int $signal): self
    {
        $failure = new self(errorCode: AsyncCode::SignalRegistrationFailed, message: sprintf('The handler for signal %d could not be installed: it is not a signal number on this platform.', $signal));
        $failure->signal = $signal;

        return $failure;
    }

    public static function refused(int $signal): self
    {
        $failure = new self(errorCode: AsyncCode::SignalRegistrationFailed, message: sprintf('The handler for signal %d could not be installed: pcntl_signal() refused it.', $signal));
        $failure->signal = $signal;

        return $failure;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the reason, which states it (Specification 4.8.1 §8.4; ADR-013).
     */
    public static function registrationFailed(int $signal, string $reason = ''): self
    {
        $suffix = $reason === '' ? '.' : ': ' . self::quote($reason) . '.';

        $failure = new self(errorCode: AsyncCode::SignalRegistrationFailed, message: sprintf('The handler for signal %d could not be installed', $signal) . $suffix);
        $failure->signal = $signal;

        return $failure;
    }
}
