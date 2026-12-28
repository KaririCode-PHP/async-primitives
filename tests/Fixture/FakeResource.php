<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Fixture;

use KaririCode\AsyncPrimitives\Contract\PoolableResource;

/**
 * Test-only poolable resource whose hooks can be made to fail.
 */
final class FakeResource implements PoolableResource
{
    private bool $healthy = true;
    private bool $closed = false;
    private int $resetCount = 0;
    private ?\Throwable $resetFailure = null;
    private ?\Throwable $healthFailure = null;
    private ?\Throwable $closeFailure = null;
    private string $suspendingHook = '';

    public function __construct(
        public readonly string $id,
    ) {}

    public function isHealthy(): bool
    {
        $this->suspendWhenAsked('isHealthy');

        if ($this->healthFailure !== null) {
            throw $this->healthFailure;
        }

        return $this->healthy && !$this->closed;
    }

    public function reset(): void
    {
        $this->suspendWhenAsked('reset');

        if ($this->resetFailure !== null) {
            throw $this->resetFailure;
        }

        ++$this->resetCount;
    }

    public function close(): void
    {
        $this->suspendWhenAsked('close');

        $this->closed = true;

        if ($this->closeFailure !== null) {
            throw $this->closeFailure;
        }
    }

    public function markUnhealthy(): void
    {
        $this->healthy = false;
    }

    public function failResetWith(\Throwable $failure): void
    {
        $this->resetFailure = $failure;
    }

    public function failHealthCheckWith(\Throwable $failure): void
    {
        $this->healthFailure = $failure;
    }

    public function failCloseWith(\Throwable $failure): void
    {
        $this->closeFailure = $failure;
    }

    /** The next call of this hook suspends the current fiber once. */
    public function suspendIn(string $hook): void
    {
        $this->suspendingHook = $hook;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    public function resetCount(): int
    {
        return $this->resetCount;
    }

    private function suspendWhenAsked(string $hook): void
    {
        if ($this->suspendingHook === $hook) {
            $this->suspendingHook = '';
            \Fiber::suspend();
        }
    }
}
