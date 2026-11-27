<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * Thrown when no suitable async runtime can be detected and the
 * requested operation requires one.
 *
 * @since 4.0.0
 */
final class RuntimeNotDetectedException extends AsyncPrimitivesException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 1300);
    }

    public static function noRuntime(string $capability = 'async runtime'): self
    {
        return new self(
            "No suitable {$capability} detected. "
            . 'Install ext-swoole, ext-openswoole, RoadRunner, or revolt/event-loop.',
        );
    }
}
