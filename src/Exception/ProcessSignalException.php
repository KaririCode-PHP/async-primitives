<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * Thrown when a POSIX signal handler fails to register or
 * a signal-triggered shutdown encounters an error.
 *
 * @since 4.0.0
 */
final class ProcessSignalException extends AsyncPrimitivesException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 1400);
    }

    public static function registrationFailed(int $signal, string $reason = ''): self
    {
        $signalName = self::signalName($signal);
        $message = "Signal handling error for {$signalName}";

        if ($reason !== '') {
            $message .= ": {$reason}";
        }

        return new self($message);
    }

    private static function signalName(int $signal): string
    {
        $name = \function_exists('pcntl_strsignal') ? pcntl_strsignal($signal) : false;

        return \is_string($name) ? $name : "signal {$signal}";
    }
}
