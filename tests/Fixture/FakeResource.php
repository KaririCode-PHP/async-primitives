<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Fixture;

use KaririCode\AsyncPrimitives\Contract\PoolableResource;

/**
 * Test-only poolable resource.
 */
final class FakeResource implements PoolableResource
{
    private bool $healthy = true;
    private bool $closed = false;
    private int $resetCount = 0;

    public function __construct(
        public readonly string $id,
    ) {}

    public function isHealthy(): bool
    {
        return $this->healthy && !$this->closed;
    }

    public function reset(): void
    {
        ++$this->resetCount;
    }

    public function close(): void
    {
        $this->closed = true;
    }

    public function markUnhealthy(): void
    {
        $this->healthy = false;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    public function resetCount(): int
    {
        return $this->resetCount;
    }
}
