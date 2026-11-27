<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Pool;

use KaririCode\AsyncPrimitives\Contract\HealthChecker;
use KaririCode\AsyncPrimitives\Contract\Pool;
use KaririCode\AsyncPrimitives\Contract\PoolableResource;
use KaririCode\AsyncPrimitives\Exception\PoolExhaustedException;

/**
 * Generic resource pool with health checking and adaptive sizing.
 *
 * Thread-safe within a single PHP process (no shared-nothing
 * concerns). For multi-process pools, use an external coordinator
 * (e.g., Redis-based semaphore).
 *
 * Preconditions: the factory must return a new, ready resource on every
 * call; acquire() does not wait — with maxSize resources in use it throws
 * PoolExhaustedException (1100) at once; release() and destroy() take
 * resources this pool handed out, once each.
 *
 * Thread-safety: one process: share it among that process's fibers, never
 * across processes; each resource goes to one borrower at a time.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Pool\GenericPool;
 *     use KaririCode\AsyncPrimitives\Pool\PoolConfiguration;
 *
 *     $pool = new GenericPool(
 *         static fn (): DatabaseConnection => DatabaseConnection::open($dsn),
 *         new PoolConfiguration(minSize: 2, maxSize: 10),
 *     );
 *     $connection = $pool->acquire(); // PoolExhaustedException when all 10 are in use
 *     $pool->release($connection);
 *
 * @since 4.0.0
 *
 * @template TResource of PoolableResource
 * @implements Pool<TResource>
 */
final class GenericPool implements Pool
{
    /** @var \SplQueue<TResource> */
    private \SplQueue $idle;

    /** @var array<string, TResource> Keyed by resource id(). */
    private array $active = [];

    private readonly HealthChecker $healthChecker;

    public readonly PoolStatistics $statistics;

    /**
     * @param \Closure(): TResource $factory Creates new resources on demand
     */
    public function __construct(
        private readonly \Closure $factory,
        private readonly PoolConfiguration $config = new PoolConfiguration(),
        ?HealthChecker $healthChecker = null,
    ) {
        $this->idle = new \SplQueue();
        $this->healthChecker = $healthChecker ?? new DefaultHealthChecker();
        $this->statistics = new PoolStatistics();

        if ($this->config->warmupOnCreate) {
            $this->warmup();
        }
    }

    #[\Override]
    public function acquire(): PoolableResource
    {
        $this->statistics->recordAcquisition();

        // Try reusing an idle resource
        while (!$this->idle->isEmpty()) {
            /** @var TResource $resource */
            $resource = $this->idle->dequeue();

            if ($this->config->healthCheckOnAcquire && !$this->healthChecker->check($resource)) {
                $this->statistics->recordHealthCheckFailure();
                $this->destroyResource($resource);

                continue;
            }

            $resource->reset();
            $this->active[$resource->id] = $resource;

            return $resource;
        }

        // Create a new resource if under capacity
        if ($this->size < $this->config->maxSize) {
            return $this->createAndTrack();
        }

        $this->statistics->recordExhaustion();

        throw PoolExhaustedException::exhausted(
            $this->config->maxSize,
            count($this->active),
        );
    }

    #[\Override]
    public function release(PoolableResource $resource): void
    {
        unset($this->active[$resource->id]);
        $this->statistics->recordRelease();
        $this->idle->enqueue($resource);
    }

    #[\Override]
    public function destroy(PoolableResource $resource): void
    {
        unset($this->active[$resource->id]);
        $this->destroyResource($resource);
    }

    #[\Override]
    public function close(): void
    {
        foreach ($this->active as $resource) {
            $this->destroyResource($resource);
        }

        while (!$this->idle->isEmpty()) {
            $this->destroyResource($this->idle->dequeue());
        }

        $this->active = [];
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function warmup(): void
    {
        for ($i = 0; $i < $this->config->minSize; ++$i) {
            $resource = $this->createResource();
            $this->idle->enqueue($resource);
        }
    }

    /** @return TResource */
    private function createAndTrack(): PoolableResource
    {
        $resource = $this->createResource();
        $this->active[$resource->id] = $resource;

        return $resource;
    }

    /** @return TResource */
    private function createResource(): PoolableResource
    {
        $this->statistics->recordCreation();

        return ($this->factory)();
    }

    private function destroyResource(PoolableResource $resource): void
    {
        $this->statistics->recordDestruction();

        try {
            $resource->close();
        } catch (\Throwable) {
            // Best-effort cleanup; resource is being discarded
        }
    }

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored */
    public int $activeCount {
        get => count($this->active);
    }

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored */
    public int $idleCount {
        get => $this->idle->count();
    }

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored */
    public int $size {
        get => count($this->active) + $this->idle->count();
    }
}
