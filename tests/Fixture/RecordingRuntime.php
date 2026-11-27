<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Fixture;

use KaririCode\AsyncPrimitives\Contract\AsyncRuntime;

/** An AsyncRuntime that records the pauses it is asked for. */
final class RecordingRuntime implements AsyncRuntime
{
    /** @var list<int> */
    public array $sleeps = [];

    public string $name {
        get => 'recording';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function supportsCoroutines(): bool
    {
        return true;
    }

    public function supportsSignals(): bool
    {
        return false;
    }

    public function supportsTimers(): bool
    {
        return false;
    }

    public function sleep(int $milliseconds): void
    {
        $this->sleeps[] = $milliseconds;
    }

    public function delay(int $milliseconds, callable $callback): int
    {
        return 0;
    }

    public function cancel(string|int $timerId): void {}
}
