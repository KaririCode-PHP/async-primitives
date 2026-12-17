<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Exception\ConfigurationException;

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
 *     throw ProcessSignalException::pcntlUnavailable(SIGTERM);
 *
 * References: PHP manual, pcntl_signal(); KaririCode Spec V4.3.3 §8.4;
 * ADR-007.
 *
 * @see https://www.php.net/manual/en/function.pcntl-signal.php
 *
 * @api
 */
final class ProcessSignalException extends ConfigurationException
{
    /** The number of the signal whose handler could not be installed. */
    public private(set) int $signal;

    private function __construct(AsyncCode $code, string $message, int $signal)
    {
        parent::__construct($code, $message);
        $this->signal = $signal;
    }

    public static function pcntlUnavailable(int $signal): self
    {
        return new self(code: AsyncCode::SignalRegistrationFailed, message: sprintf('The handler for signal %d could not be installed: ext-pcntl is not available.', $signal), signal: $signal);
    }

    public static function uncatchable(int $signal): self
    {
        return new self(code: AsyncCode::SignalRegistrationFailed, message: sprintf('The handler for signal %d could not be installed: SIGKILL and SIGSTOP cannot be caught.', $signal), signal: $signal);
    }

    public static function notASignal(int $signal): self
    {
        return new self(code: AsyncCode::SignalRegistrationFailed, message: sprintf('The handler for signal %d could not be installed: it is not a signal number on this platform.', $signal), signal: $signal);
    }

    public static function refused(int $signal): self
    {
        return new self(code: AsyncCode::SignalRegistrationFailed, message: sprintf('The handler for signal %d could not be installed: pcntl_signal() refused it.', $signal), signal: $signal);
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the reason, which states it (Specification 4.8.1 §8.4; ADR-013).
     */
    public static function registrationFailed(int $signal, string $reason = ''): self
    {
        $suffix = $reason === '' ? '.' : ': ' . self::quote($reason) . '.';

        return new self(code: AsyncCode::SignalRegistrationFailed, message: sprintf('The handler for signal %d could not be installed', $signal) . $suffix, signal: $signal);
    }
}
